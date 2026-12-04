<?php
/**
 * AI照相馆 · 公安回执单账号绑定（接口契约预留层，本阶段不真实对接公安系统）
 * ============================================================
 * 职责边界：
 *   - 账号绑定 CRUD：按 租户(aid)+商户(bid)+平台(platform) 维度配置公安回执平台的
 *     接口地址/回调地址/账号标识/凭证；凭证 AES-256-CBC 加密落库，任何接口响应与
 *     日志均不回显凭证（明文或密文），仅回显「已设置/未设置」。
 *   - 连通性测试：仅做地址可达性探测（HEAD/GET 超时 5s）；真实协议握手返回
 *     not_integrated 契约占位，供后续对接时替换。
 *   - 回执提交状态查询/维护：读写 photo_order 的 receipt_* 预留字段。
 * 数据表：ddwx_photo_police_account（绑定）/ ddwx_photo_police_log（操作留痕）
 *         建表与订单预留列见 install/photo_idcard_receipt_preset.sql（幂等）。
 * 视图：app/view/photo_police/{index,edit,receipts}.html（layui 后台范式）
 * 菜单：app/common/Menu.php「创作」分组 →「公安回执账号」
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;
use think\facade\Env;

class PhotoPolice extends Common
{
    // 绑定状态字典
    public static $statusMap = [0 => '未绑定', 1 => '已绑定', 2 => '异常'];
    // 回执状态字典（photo_order.receipt_status）
    public static $receiptMap = [0 => '未申报', 1 => '待提交', 2 => '已提交待审核', 3 => '审核通过', 4 => '审核驳回'];

    /**
     * 凭证加密主密钥：站点 .env 的 apiv1.JWT_SECRET 派生（按 aid 隔离域），
     * 不落库不入日志；缺失时拒绝绑定（防明文降级）。
     */
    private function credKey()
    {
        $secret = (string)Env::get('apiv1.JWT_SECRET', '');
        if ($secret === '') return null;
        return hash('sha256', $secret . '|photo_police|' . aid, true);
    }

    /** AES-256-CBC 加密，输出 base64(iv + 密文)；明文仅存在于本次调用栈内 */
    private function credEncrypt($plain)
    {
        $key = $this->credKey();
        if ($key === null) return false;
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        return $cipher === false ? false : base64_encode($iv . $cipher);
    }

    /** 解密（仅未来服务端对接公安接口时使用，禁止在响应/日志中输出结果） */
    private function credDecrypt($encoded)
    {
        $key = $this->credKey();
        if ($key === null || $encoded === '') return false;
        $raw = base64_decode((string)$encoded, true);
        if ($raw === false || strlen($raw) <= 16) return false;
        return openssl_decrypt(substr($raw, 16), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr($raw, 0, 16));
    }

    /** 操作留痕（detail 由调用方保证不含凭证） */
    private function log($accountId, $action, $detail)
    {
        Db::name('photo_police_log')->insert([
            'aid' => aid, 'bid' => 0, 'account_id' => intval($accountId),
            'action' => $action, 'admin_uid' => isset($this->admin['id']) ? intval($this->admin['id']) : 0,
            'detail' => mb_substr((string)$detail, 0, 480), 'createtime' => time(),
        ]);
    }

    /** 绑定列表（凭证字段只回显 has_credential 布尔，密文不出库表查询范围） */
    public function index()
    {
        if (request()->isAjax()) {
            $list = Db::name('photo_police_account')->where('aid', aid)
                ->order('id desc')->limit(200)->select()->toArray();
            foreach ($list as &$row) {
                $row['has_credential'] = $row['credential_cipher'] !== '' && $row['credential_cipher'] !== null;
                unset($row['credential_cipher']);
                $row['status_text'] = isset(self::$statusMap[$row['bind_status']]) ? self::$statusMap[$row['bind_status']] : '未知';
            }
            unset($row);
            return json(['code' => 0, 'msg' => '查询成功', 'count' => count($list), 'data' => $list]);
        }
        return View::fetch();
    }

    /** 新增/编辑弹窗（凭证不回显，编辑留空=保持不变） */
    public function edit()
    {
        $id = input('param.id/d', 0);
        if ($id) {
            $info = Db::name('photo_police_account')->where('aid', aid)->where('id', $id)->find();
            if (!$info) return json(['status' => 0, 'msg' => '绑定记录不存在']);
            $info['has_credential'] = $info['credential_cipher'] !== '' && $info['credential_cipher'] !== null;
            unset($info['credential_cipher']);
        } else {
            $info = ['id' => '', 'name' => '', 'platform' => 'default', 'api_url' => '', 'notify_url' => '', 'app_id' => '', 'remark' => '', 'has_credential' => false];
        }
        View::assign('info', $info);
        return View::fetch();
    }

    /**
     * 保存绑定（bind_status 由 test/对接流程推进，这里只管配置写入）
     * 凭证留空且已有密文 → 保持原凭证不变（编辑不误清）
     */
    public function save()
    {
        $info = input('post.info/a', []);
        $id = intval(isset($info['id']) ? $info['id'] : 0);
        $name = trim((string)(isset($info['name']) ? $info['name'] : ''));
        $platform = trim((string)(isset($info['platform']) ? $info['platform'] : ''));
        if ($name === '') return json(['status' => 0, 'msg' => '请填写账号名称']);
        if (mb_strlen($name) > 100) return json(['status' => 0, 'msg' => '账号名称不能超过100个字']);
        if ($platform === '' || !preg_match('/^[a-z0-9_]{1,32}$/i', $platform)) return json(['status' => 0, 'msg' => '平台标识仅允许字母数字下划线（1-32位）']);
        $data = [
            'name' => $name,
            'platform' => strtolower($platform),
            'api_url' => $this->normUrl(isset($info['api_url']) ? $info['api_url'] : ''),
            'notify_url' => $this->normUrl(isset($info['notify_url']) ? $info['notify_url'] : ''),
            'app_id' => mb_substr(trim((string)(isset($info['app_id']) ? $info['app_id'] : '')), 0, 128),
            'remark' => mb_substr(trim((string)(isset($info['remark']) ? $info['remark'] : '')), 0, 255),
            'updatetime' => time(),
        ];
        $cred = trim((string)(isset($info['credential']) ? $info['credential'] : ''));
        if ($cred !== '') {
            if ($this->credKey() === null) return json(['status' => 0, 'msg' => '站点缺少加密主密钥（apiv1.JWT_SECRET），无法安全存储凭证']);
            $enc = $this->credEncrypt($cred);
            if ($enc === false) return json(['status' => 0, 'msg' => '凭证加密失败']);
            $data['credential_cipher'] = $enc;
        }
        if ($id) {
            $row = Db::name('photo_police_account')->where('aid', aid)->where('id', $id)->find();
            if (!$row) return json(['status' => 0, 'msg' => '绑定记录不存在']);
            Db::name('photo_police_account')->where('aid', aid)->where('id', $id)->update($data);
            $this->log($id, 'bind', '更新绑定：' . $data['platform'] . '/' . $data['name'] . ($cred !== '' ? '（含凭证轮换）' : ''));
        } else {
            $dup = Db::name('photo_police_account')->where('aid', aid)->where('platform', $data['platform'])->where('name', $data['name'])->find();
            if ($dup) return json(['status' => 0, 'msg' => '同平台下已存在同名绑定']);
            $data['aid'] = aid; $data['bid'] = 0; $data['bind_status'] = 0;
            $data['last_test_time'] = 0; $data['last_test_msg'] = '';
            $data['createtime'] = time();
            $id = Db::name('photo_police_account')->insertGetId($data);
            $this->log($id, 'bind', '新增绑定：' . $data['platform'] . '/' . $data['name']);
        }
        return json(['status' => 1, 'msg' => '保存成功', 'data' => ['id' => $id]]);
    }

    /** 解绑：置为未绑定并清除凭证密文（保留配置便于重新绑定） */
    public function unbind()
    {
        $id = input('post.id/d', 0);
        $row = Db::name('photo_police_account')->where('aid', aid)->where('id', $id)->find();
        if (!$row) return json(['status' => 0, 'msg' => '绑定记录不存在']);
        Db::name('photo_police_account')->where('aid', aid)->where('id', $id)->update([
            'bind_status' => 0, 'credential_cipher' => '', 'updatetime' => time(),
        ]);
        $this->log($id, 'unbind', '解绑并清除凭证：' . $row['platform'] . '/' . $row['name']);
        return json(['status' => 1, 'msg' => '已解绑']);
    }

    /**
     * 连通性测试：地址可达性探测 + 协议握手占位。
     * 真实公安平台协议本阶段未对接：reachable 仅代表网络可达，
     * contract 固定 not_integrated，对接完成后由实现替换。
     */
    public function test()
    {
        $id = input('post.id/d', 0);
        $row = Db::name('photo_police_account')->where('aid', aid)->where('id', $id)->find();
        if (!$row) return json(['status' => 0, 'msg' => '绑定记录不存在']);
        $url = (string)$row['api_url'];
        $reachable = false; $httpCode = 0; $err = '';
        if ($url !== '') {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false]);
            curl_exec($ch);
            if (curl_errno($ch)) $err = curl_error($ch);
            $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
            curl_close($ch);
            $reachable = $httpCode > 0;
        }
        $msg = $url === '' ? '未配置接口地址' : ($reachable ? '网络可达 HTTP ' . $httpCode . '；协议未对接(not_integrated)' : '不可达：' . $err);
        Db::name('photo_police_account')->where('aid', aid)->where('id', $id)->update([
            'last_test_time' => time(), 'last_test_msg' => mb_substr($msg, 0, 240),
            'bind_status' => $reachable ? intval($row['bind_status']) : 2, 'updatetime' => time(),
        ]);
        $this->log($id, 'test', $msg);
        return json(['status' => 1, 'msg' => $msg, 'data' => ['reachable' => $reachable, 'http_code' => $httpCode, 'contract' => 'not_integrated']]);
    }

    /**
     * 回执单提交状态查询（photo_order 预留字段视角）
     * GET：layui table 数据源；筛选：回执状态 / 回执号 / 订单号
     */
    public function receipts()
    {
        if (request()->isAjax()) {
            $where = [['o.aid', '=', aid]];
            $rs = input('param.receipt_status', '');
            if ($rs !== '' && is_numeric($rs)) $where[] = ['o.receipt_status', '=', intval($rs)];
            if (input('param.receipt_no')) $where[] = ['o.receipt_no', 'like', '%' . input('param.receipt_no') . '%'];
            if (input('param.ordernum')) $where[] = ['o.ordernum', 'like', '%' . input('param.ordernum') . '%'];
            $page = max(1, input('param.page/d', 1));
            $limit = max(1, min(50, input('param.limit/d', 20)));
            $base = Db::name('photo_order')->alias('o')->where($where);
            $count = (clone $base)->count();
            $list = $base->field('o.id,o.ordernum,o.mid,o.template_id,o.template_name,o.status,o.receipt_no,o.receipt_status,o.receipt_file,o.receipt_time,o.receipt_audit_msg,o.createtime')
                ->order('o.id desc')->page($page, $limit)->select()->toArray();
            foreach ($list as &$row) {
                $row['receipt_status_text'] = isset(self::$receiptMap[$row['receipt_status']]) ? self::$receiptMap[$row['receipt_status']] : '未知';
                $row['has_receipt_file'] = $row['receipt_file'] !== '';
                unset($row['receipt_file']);
            }
            unset($row);
            return json(['code' => 0, 'msg' => '查询成功', 'count' => $count, 'data' => $list]);
        }
        View::assign('statusMap', self::$receiptMap);
        $opts = '';
        foreach (self::$receiptMap as $k => $v) $opts .= '<option value="' . $k . '">' . $v . '</option>';
        View::assign('statusOptions', $opts);
        return View::fetch();
    }

    /**
     * 回执状态人工维护（对接前的运营兜底通道；真实对接后由回调写入，本接口收敛权限）
     * POST orderid receipt_status [receipt_no] [receipt_audit_msg]
     */
    public function receiptUpdate()
    {
        $orderId = input('post.orderid/d', 0);
        $st = input('post.receipt_status', '');
        if ($st === '' || !isset(self::$receiptMap[intval($st)])) return json(['status' => 0, 'msg' => '回执状态不合法']);
        $order = Db::name('photo_order')->where('aid', aid)->where('id', $orderId)->find();
        if (!$order) return json(['status' => 0, 'msg' => '订单不存在']);
        $data = ['receipt_status' => intval($st), 'receipt_time' => time()];
        $rn = trim((string)input('post.receipt_no', ''));
        if ($rn !== '') $data['receipt_no'] = mb_substr($rn, 0, 64);
        $am = trim((string)input('post.receipt_audit_msg', ''));
        if ($am !== '') $data['receipt_audit_msg'] = mb_substr($am, 0, 255);
        Db::name('photo_order')->where('aid', aid)->where('id', $orderId)->update($data);
        $this->log(0, 'submit', '订单' . $order['ordernum'] . '回执状态置为' . self::$receiptMap[intval($st)] . ($rn !== '' ? ' 回执号:' . $rn : ''));
        return json(['status' => 1, 'msg' => '已更新']);
    }

    /** URL 归一化：仅允许 http(s)，去空白防 SSRF 变体注入 */
    private function normUrl($u)
    {
        $u = trim((string)$u);
        if ($u === '') return '';
        if (!preg_match('#^https?://#i', $u)) return '';
        return mb_substr($u, 0, 255);
    }
}
