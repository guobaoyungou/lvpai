<?php
// +----------------------------------------------------------------------
// | api.eivie.cn v1 — 多商户域接口（M6：商户注册=会员认证成商户/登录/资料/申请状态）
// +----------------------------------------------------------------------
// | 复用存量（零新表）：
// |   入驻 = ddwx_business(status=0 待审核) + ddwx_admin_user 商户端账号(bid,isadmin=1,pwd=md5)
// |   审核 = 后台既有 Business::setcheckst（通过 status=1 / 驳回写 reason）
// |   商户登录 = admin_user 校验 + business.status=1 → 商户 token(scope=business,bid)
// | 安全注记：admin_user.pwd 必须写 md5（存量 Login.php 硬比对，写 bcrypt 即锁死存量商户后台），
// |   补偿 = 场景限流（账号+IP 双维度）+ 密码强度校验 + TLS；中期随 8.2 迁移 bcrypt 化（方案 R9）
// +----------------------------------------------------------------------
namespace app\controller\v1;

use app\common\apiv1\TokenService;
use think\facade\Db;
use think\facade\Log;

class Business extends Base
{
    /** 商户自助可改字段白名单（名称/费率改动需后台重审，不在白名单内） */
    protected $editableFields = ['logo', 'pics', 'desc', 'content', 'tel', 'weixin', 'address', 'longitude', 'latitude', 'start_hours', 'end_hours', 'is_open', 'return_name', 'return_tel', 'return_address'];

    /**
     * POST /v1/business/register —— 商户注册（= 会员认证成商户，须会员登录态）
     * {name, cid, linkman, linktel, tel, address, logo?, pics?, zhengming?, longitude?, latitude?, username, password}
     */
    public function register()
    {
        $this->needAuth();
        // 提交场景限流（IP+会员维度）
        $limit = rate_limit_check('settel_sub', $this->mid, '');
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return $this->fail(1301, isset($limit['msg']) ? $limit['msg'] : '请求过于频繁', 429);
        }
        $data = [
            'name'      => trim((string)input('post.name', '')),
            'cid'       => trim((string)input('post.cid', '0')),
            'linkman'   => trim((string)input('post.linkman', '')),
            'linktel'   => trim((string)input('post.linktel', '')),
            'tel'       => trim((string)input('post.tel', '')),
            'address'   => trim((string)input('post.address', '')),
            'logo'      => trim((string)input('post.logo', '')),
            'pics'      => trim((string)input('post.pics', '')),
            'zhengming' => trim((string)input('post.zhengming', '')),
            'longitude' => trim((string)input('post.longitude', '')),
            'latitude'  => trim((string)input('post.latitude', '')),
        ];
        $username = trim((string)input('post.username', ''));
        $password = (string)input('post.password', '');
        if ($data['name'] === '' || $data['linkman'] === '' || $data['address'] === '') {
            return $this->fail(1001, '商户名称/联系人/地址不能为空');
        }
        if (!preg_match('/^1\d{10}$/', $data['linktel'])) {
            return $this->fail(1001, '联系人手机号格式错误');
        }
        if ($username === '' || !preg_match('/^[\x{4e00}-\x{9fa5}A-Za-z0-9_]{3,30}$/u', $username)) {
            return $this->fail(1001, '商户账号需 3-30 位字母/数字/下划线/中文');
        }
        if (!Auth::checkPwdStrength($password)) {
            return $this->fail(1001, '商户密码至少 8 位，且需包含字母和数字');
        }
        // 已有商户查重：该会员名下存在待审核或已通过商户 → 冲突（驳回可改后重提）
        $mine = Db::name('business')->where('aid', aid)->where('mid', $this->mid)->find();
        if ($mine && in_array(intval($mine['status']), [0, 1], true)) {
            return $this->fail(2003, intval($mine['status']) == 0 ? '您已有待审核的商户申请' : '您已是商户，无需重复入驻', 409);
        }
        // 商户账号全局查重（沿用存量 Login 全局 un 唯一语义）
        $hasUn = Db::name('admin_user')->where('un', $username)->count();
        if ($hasUn > 0) {
            return $this->fail(2004, '该商户账号已存在', 409);
        }
        // 费率：商户分类优先（复用 business_category.feepercent），否则平台默认
        $feepercent = null;
        if ($data['cid'] !== '' && $data['cid'] !== '0') {
            $cat = Db::name('business_category')->where('aid', aid)->where('id', intval($data['cid']))->find();
            if (!$cat) {
                return $this->fail(1001, '商户分类不存在');
            }
            if (!is_null($cat['feepercent'])) {
                $feepercent = $cat['feepercent'];
            }
        }
        if ($feepercent === null) {
            $bset = getBusinessSysset(aid, 'default_rate');
            $feepercent = $bset ? $bset : 0;
        }
        $now = time();
        Db::startTrans();
        try {
            $bid = Db::name('business')->insertGetId([
                'aid'        => aid,
                'mid'        => $this->mid,
                'cid'        => $data['cid'] !== '' ? $data['cid'] : '0',
                'name'       => $data['name'],
                'logo'       => $data['logo'],
                'pics'       => $data['pics'],
                'desc'       => '',
                'linkman'    => $data['linkman'],
                'linktel'    => $data['linktel'],
                'tel'        => $data['tel'],
                'address'    => $data['address'],
                'zhengming'  => $data['zhengming'],
                'longitude'  => $data['longitude'],
                'latitude'   => $data['latitude'],
                'feepercent' => $feepercent,
                'status'     => 0, // 待审核（后台 Business::setcheckst 审核通过置 1）
                'createtime' => $now,
            ]);
            Db::name('admin_user')->insert([
                'aid'        => aid,
                'bid'        => $bid,
                'mid'        => $this->mid,
                'un'         => $username,
                'pwd'        => md5($password), // 存量体系 md5 硬比对约束，见文件头安全注记
                'auth_type'  => 1,
                'isadmin'    => 1,
                'random_str' => random(16),
                'createtime' => $now,
            ]);
            Db::commit();
        } catch (\think\Exception $e) {
            Db::rollback();
            Log::record('[apiv1] 商户注册失败 mid=' . $this->mid . ' err=' . $e->getMessage(), 'error');
            return $this->fail(1500, '提交失败，请稍后重试', 500);
        }
        Log::record('[apiv1] 商户入驻申请 bid=' . $bid . ' mid=' . $this->mid . ' un=' . $username, 'info');
        return $this->ok([
            'bid'         => intval($bid),
            'status'      => 0,
            'status_text' => '待审核',
            'notice'      => '申请已提交，审核结果将以站内消息通知；审核通过后可用商户账号登录',
        ], '提交成功');
    }

    /**
     * GET /v1/business/apply/status —— 会员视角：我的商户申请/商户状态
     */
    public function applyStatus()
    {
        $this->needAuth();
        $b = Db::name('business')->where('aid', aid)->where('mid', $this->mid)
            ->order('id desc')->find();
        if (!$b) {
            return $this->ok(['applied' => 0], '尚未申请商户');
        }
        $statusMap = [0 => '待审核', 1 => '已通过', 2 => '已驳回', 3 => '已停用'];
        return $this->ok([
            'applied'     => 1,
            'bid'         => intval($b['id']),
            'name'        => (string)$b['name'],
            'status'      => intval($b['status']),
            'status_text' => isset($statusMap[intval($b['status'])]) ? $statusMap[intval($b['status'])] : '未知',
            'reason'      => (string)$b['reason'], // 驳回原因
            'endtime'     => $b['endtime'] ? date('c', intval($b['endtime'])) : '',
            'created_at'  => $b['createtime'] ? date('c', intval($b['createtime'])) : '',
        ]);
    }

    /**
     * POST /v1/business/login —— 商户登录（公开接口，账号+IP 双维度限流防暴力破解）
     * {username, password}
     */
    public function login()
    {
        $limit = rate_limit_check('pwd_login', 0, (string)input('post.username', ''));
        if (!empty($limit) && isset($limit['status']) && $limit['status'] == 0) {
            return $this->fail(1301, isset($limit['msg']) ? $limit['msg'] : '请求过于频繁', 429);
        }
        $username = trim((string)input('post.username', ''));
        $password = (string)input('post.password', '');
        if ($username === '' || $password === '') {
            return $this->fail(1001, '账号和密码不能为空');
        }
        // 显式字段查询：避免全字段 find()（admin_user 表存在历史数据触发 php74-fpm SIGSEGV 的实测坑）
        $user = Db::name('admin_user')
            ->where('un', $username)
            ->field('id,aid,bid,mid,un,pwd,isadmin,status')
            ->find();
        $passed = false;
        $needRehash = false;
        if ($user && intval($user['bid']) > 0 && intval($user['isadmin']) == 1 && intval($user['status']) == 1) {
            $passed = Auth::verifyPwd($password, $user['pwd'], $needRehash);
        }
        if (!$passed) {
            Log::record('[apiv1] 商户登录失败 un=' . $username . ' ip=' . request()->ip(), 'info');
            return $this->fail(1102, '账号或密码错误');
        }
        $biz = Db::name('business')
            ->where('aid', aid)
            ->where('id', intval($user['bid']))
            ->field('id,aid,mid,name,logo,cid,linkman,linktel,address,status,is_open,start_hours,end_hours,feepercent,money,endtime,createtime,reason')
            ->find();
        if (!$biz) {
            return $this->fail(1102, '账号或密码错误');
        }
        if (intval($biz['status']) == 0) {
            return $this->fail(1104, '商户尚未通过审核', 403);
        }
        if (intval($biz['status']) == 2) {
            return $this->fail(1104, '商户申请已被驳回：' . ($biz['reason'] ? $biz['reason'] : '请联系平台'), 403);
        }
        if (intval($biz['status']) != 1) {
            return $this->fail(1104, '商户状态异常，请联系平台', 403);
        }
        $tokens = TokenService::issue(aid, intval($user['mid']), TokenService::SCOPE_BUSINESS, intval($user['bid']));
        if (!$tokens) {
            return $this->fail(1500, '服务配置异常', 500);
        }
        Db::name('admin_user')->where('id', $user['id'])->update(['ip' => request()->ip(), 'logintime' => time()]);
        Log::record('[apiv1] 商户登录 bid=' . $user['bid'] . ' un=' . $username, 'info');
        $tokens['business'] = $this->businessBrief($biz);
        return $this->ok($tokens);
    }

    /**
     * GET /v1/business/profile —— 商户资料（商户 token）
     */
    public function profile()
    {
        $this->needBusinessAuth();
        $biz = Db::name('business')->where('aid', aid)->where('id', $this->bid)->find();
        if (!$biz) {
            return $this->fail(1404, '商户不存在', 404);
        }
        return $this->ok($this->businessBrief($biz));
    }

    /**
     * PUT /v1/business/profile —— 商户自助改资料（白名单字段）
     */
    public function update()
    {
        $this->needBusinessAuth();
        $post = input('put.');
        if (!is_array($post) || empty($post)) {
            $post = input('post.');
        }
        if (!is_array($post) || empty($post)) {
            return $this->fail(1001, '参数错误');
        }
        $update = [];
        foreach ($this->editableFields as $f) {
            if (isset($post[$f]) && is_string($post[$f])) {
                $val = trim($post[$f]);
                if ($f === 'tel' && $val !== '' && !preg_match('/^[\d\-]{5,20}$/', $val)) {
                    return $this->fail(1001, '客服电话格式错误');
                }
                if (in_array($f, ['start_hours', 'end_hours'], true) && $val !== '' && !preg_match('/^\d{2}:\d{2}$/', $val)) {
                    return $this->fail(1001, '营业时间格式错误（HH:MM）');
                }
                if ($f === 'is_open') {
                    $val = in_array($val, ['1', '0'], true) ? $val : '1';
                }
                $update[$f] = $val;
            }
        }
        if (empty($update)) {
            return $this->fail(1001, '没有可更新的字段（白名单：' . implode('/', $this->editableFields) . '）');
        }
        Db::name('business')->where('aid', aid)->where('id', $this->bid)->update($update);
        return $this->ok(['updated' => count($update)], '保存成功');
    }

    // —————————————————— 内部方法 ——————————————————

    /** 商户简要信息（脱敏：不输出收款/结算配置） */
    protected function businessBrief($biz)
    {
        return [
            'bid'        => intval($biz['id']),
            'name'       => (string)$biz['name'],
            'logo'       => $biz['logo'] ? (string)$biz['logo'] : '',
            'cid'        => (string)$biz['cid'],
            'linkman'    => (string)$biz['linkman'],
            'linktel'    => $this->maskTel($biz['linktel']),
            'address'    => (string)$biz['address'],
            'status'     => intval($biz['status']),
            'is_open'    => intval($biz['is_open']),
            'start_hours' => (string)$biz['start_hours'],
            'end_hours'  => (string)$biz['end_hours'],
            'feepercent' => floatval($biz['feepercent']),
            'money'      => number_format(floatval($biz['money']), 2, '.', ''),
            'endtime'    => $biz['endtime'] ? date('c', intval($biz['endtime'])) : '',
            'created_at' => $biz['createtime'] ? date('c', intval($biz['createtime'])) : '',
        ];
    }
}
