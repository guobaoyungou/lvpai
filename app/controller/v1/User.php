<?php
// +----------------------------------------------------------------------
// | api.eivie.cn v1 — 用户信息接口（M1：资料查询/更新、修改密码）
// +----------------------------------------------------------------------
namespace app\controller\v1;

use app\common\apiv1\TokenService;
use think\facade\Cache;
use think\facade\Db;
use think\facade\Log;

class User extends Base
{
    /**
     * GET /v1/user/profile —— 个人信息（脱敏输出）
     */
    public function profile()
    {
        $this->needAuth();
        $m = Db::name('member')->where('aid', aid)->where('id', $this->mid)
            ->field('id,nickname,headimg,tel,sex,birthday,levelid,money,score,createtime')->find();
        if (!$m) {
            return $this->fail(1404, '会员不存在', 404);
        }
        $levelName = '';
        if (intval($m['levelid']) > 0) {
            $levelName = (string)Db::name('member_level')->where('aid', aid)->where('id', intval($m['levelid']))->value('name');
        }
        return $this->ok([
            'mid'        => intval($m['id']),
            'nickname'   => (string)$m['nickname'],
            'headimg'    => $m['headimg'] ? (string)$m['headimg'] : '',
            'tel'        => $this->maskTel($m['tel']),
            'sex'        => (string)$m['sex'],
            'birthday'   => (string)$m['birthday'],
            'levelid'    => intval($m['levelid']),
            'level_name' => $levelName,
            'money'      => number_format(floatval($m['money']), 2, '.', ''),
            'score'      => intval($m['score']),
            'created_at' => $m['createtime'] ? date('c', intval($m['createtime'])) : '',
        ]);
    }

    /**
     * PUT /v1/user/profile —— 更新资料（白名单字段：nickname/headimg/sex/birthday）
     */
    public function update()
    {
        $this->needAuth();
        $post = input('put.');
        if (!is_array($post) || empty($post)) {
            $post = input('post.');
        }
        if (!is_array($post) || empty($post)) {
            return $this->fail(1001, '参数错误');
        }
        $update = [];
        if (isset($post['nickname']) && is_string($post['nickname'])) {
            $nickname = trim($post['nickname']);
            if ($nickname === '' || mb_strlen($nickname) > 30) {
                return $this->fail(1001, '昵称需 1-30 个字符');
            }
            $update['nickname'] = $nickname;
        }
        if (isset($post['headimg']) && is_string($post['headimg'])) {
            $headimg = trim($post['headimg']);
            // 仅允许 URL 或站内相对路径（v1 不继承旧全局过滤器，显式校验防存储型 XSS）
            if ($headimg !== '' && !preg_match('#^https?://[\w\.\-/:?=&%]+$#i', $headimg) && !preg_match('#^/[\w\.\-/:]+$#', $headimg)) {
                return $this->fail(1001, '头像地址格式错误');
            }
            if (mb_strlen($headimg) > 255) {
                return $this->fail(1001, '头像地址过长');
            }
            $update['headimg'] = $headimg;
        }
        if (isset($post['sex']) && is_string($post['sex'])) {
            $sex = trim($post['sex']);
            if (!in_array($sex, ['男', '女', '0', '1', '2', ''], true)) {
                return $this->fail(1001, 'sex 参数错误');
            }
            $update['sex'] = $sex;
        }
        if (isset($post['birthday']) && is_string($post['birthday'])) {
            $birthday = trim($post['birthday']);
            if ($birthday !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthday)) {
                return $this->fail(1001, '生日格式错误（YYYY-MM-DD）');
            }
            $update['birthday'] = $birthday;
        }
        if (empty($update)) {
            return $this->fail(1001, '没有可更新的字段（白名单：nickname/headimg/sex/birthday）');
        }
        Db::name('member')->where('aid', aid)->where('id', $this->mid)->update($update);
        return $this->ok(['updated' => count($update)], '保存成功');
    }

    /**
     * PUT /v1/user/password —— 修改密码（旧密码校验→bcrypt 新值→全端踢出含当前会话）
     * {old_password, new_password}
     */
    public function changePassword()
    {
        $this->needAuth();
        // 敏感账户操作限流：mid 维度 3 次/分（自含计数，不占既有场景名）
        $rlKey = 'apiv1_pwdchg_1m_' . $this->mid;
        $cnt = Cache::get($rlKey);
        if ($cnt !== null && intval($cnt) >= 3) {
            return $this->fail(1301, '操作过于频繁，请 1 分钟后再试', 429);
        }
        Cache::get($rlKey) === null ? Cache::set($rlKey, 1, 60) : Cache::inc($rlKey);

        $old = (string)input('put.old_password', '');
        $new = (string)input('put.new_password', '');
        if ($old === '' && input('post.old_password') !== null) {
            $old = (string)input('post.old_password', '');
            $new = (string)input('post.new_password', '');
        }
        if ($old === '' || $new === '') {
            return $this->fail(1001, '原密码和新密码不能为空');
        }
        if (!Auth::checkPwdStrength($new)) {
            return $this->fail(1001, '新密码至少 8 位，且需包含字母和数字');
        }
        if ($old === $new) {
            return $this->fail(1001, '新密码不能与原密码相同');
        }
        $member = Db::name('member')->where('aid', aid)->where('id', $this->mid)->field('id,pwd,isfreeze')->find();
        if (!$member) {
            return $this->fail(1404, '会员不存在', 404);
        }
        if (intval($member['isfreeze']) == 1) {
            return $this->fail(1103, '账号已冻结，请联系客服', 403);
        }
        // 存量空密码用户（未设置过密码）：引导走短信重置，不走旧密码路径
        if (!is_string($member['pwd']) || $member['pwd'] === '') {
            return $this->fail(2006, '当前账号未设置密码，请使用「忘记密码」通过短信验证码设置');
        }
        $needRehash = false;
        if (!Auth::verifyPwd($old, $member['pwd'], $needRehash)) {
            return $this->fail(1102, '原密码错误');
        }
        Db::name('member')->where('aid', aid)->where('id', $this->mid)
            ->update(['pwd' => password_hash($new, PASSWORD_BCRYPT)]);
        // 全端踢出（member scope 全部会话，含当前；客户端收到后引导重新登录）：
        // bump 密码版本灭掉所有未过期 access + revokeAll 删光 refresh
        TokenService::bumpPasswordVersion(aid, $this->mid);
        $kicked = TokenService::revokeAll(aid, $this->mid, TokenService::SCOPE_MEMBER);
        Log::record('[apiv1] 修改密码 mid=' . $this->mid . ' kicked_sessions=' . $kicked, 'info');
        return $this->ok(['kicked_sessions' => intval($kicked)], '密码修改成功，请使用新密码重新登录');
    }
}

