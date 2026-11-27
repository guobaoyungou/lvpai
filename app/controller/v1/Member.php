<?php
// +----------------------------------------------------------------------
// | api.eivie.cn v1 — 会员等级接口（M6：等级列表 / 会员升级）
// +----------------------------------------------------------------------
// | 升级语义与存量 ApiMy::levelup 对齐（零重复实现）：
// |   付费型（apply_paymoney>0）：member_levelup_order(status=0) + Payorder::createorder
// |     (type='member_levelup') → 支付后由存量链路置效（v1 零旁路开发）
// |   免费条件型（apply_paymoney<=0 且满足订单额/充值额条件）：
// |     member_levelup_order(status=1) + 复用 Payorder::member_levelup_pay() 完整置效
// |     （含等级生效/审核判定/升级奖励等存量逻辑）
// +----------------------------------------------------------------------
namespace app\controller\v1;

use app\model\Payorder;
use think\facade\Db;
use think\facade\Log;

class Member extends Base
{
    /**
     * GET /v1/member/levels —— 可申请等级列表（含申请条件与费用，标记当前等级）
     */
    public function levels()
    {
        $this->needAuth();
        $member = Db::name('member')->where('aid', aid)->where('id', $this->mid)->field('id,levelid')->find();
        if (!$member) {
            return $this->fail(1404, '会员不存在', 404);
        }
        $list = Db::name('member_level')
            ->where('aid', aid)
            ->where('islock', 0)
            ->field('id,cid,sort,name,icon,can_apply,apply_check,apply_ordermoney,apply_rechargemoney,apply_paymoney,explain')
            ->order('sort asc,id asc')
            ->select()
            ->toArray();
        // 已完成订单额/累计充值额（申请条件展示用）
        $orderMoney    = floatval(Db::name('shop_order')->where('aid', aid)->where('mid', $this->mid)->where('status', 3)->sum('totalprice'));
        $rechargeMoney = floatval(Db::name('recharge_order')->where('aid', aid)->where('mid', $this->mid)->where('status', 1)->sum('money'));
        $out = [];
        foreach ($list as $lv) {
            $out[] = [
                'levelid'          => intval($lv['id']),
                'name'             => (string)$lv['name'],
                'icon'             => $lv['icon'] ? (string)$lv['icon'] : '',
                'current'          => intval($lv['id']) == intval($member['levelid']) ? 1 : 0,
                'can_apply'        => intval($lv['can_apply']),
                'need_check'       => intval($lv['apply_check']),
                'pay_money'        => number_format(floatval($lv['apply_paymoney']), 2, '.', ''),
                'condition'        => self::conditionText($lv, $orderMoney, $rechargeMoney),
                'condition_met'    => self::conditionMet($lv, $orderMoney, $rechargeMoney) ? 1 : 0,
                'explain'          => $lv['explain'] ? (string)$lv['explain'] : '',
            ];
        }
        return $this->ok([
            'list'         => $out,
            'order_money'    => number_format($orderMoney, 2, '.', ''),
            'recharge_money' => number_format($rechargeMoney, 2, '.', ''),
        ]);
    }

    /**
     * POST /v1/member/levelup —— 申请升级 {levelid}（需 Idempotency-Key）
     */
    public function levelup()
    {
        $this->needAuth();
        $levelid = intval(input('post.levelid', 0));
        if ($levelid <= 0) {
            return $this->fail(1001, '参数错误');
        }
        $level = Db::name('member_level')->where('aid', aid)->where('id', $levelid)->find();
        if (!$level || intval($level['islock']) == 1) {
            return $this->fail(2001, '等级不存在或已停用');
        }
        if (intval($level['can_apply']) != 1) {
            return $this->fail(2001, '该等级暂不开放申请');
        }
        $member = Db::name('member')->where('aid', aid)->where('id', $this->mid)->field('id,levelid')->find();
        if (intval($member['levelid']) == $levelid) {
            return $this->fail(2002, '已是当前等级', 409);
        }
        // 幂等
        $idem = $this->idempotency($this->mid, md5('levelup:' . $levelid), 'lvup');
        if ($idem['status'] == 0) {
            $http = $idem['code'] == 1003 ? 409 : 400;
            return $this->fail($idem['code'], $idem['msg'], $http);
        }
        if (!empty($idem['repeat']) && isset($idem['data'])) {
            return $this->ok($idem['data'], '重复请求，返回原单');
        }
        // 申请条件（对齐存量语义：无条件 or 订单额 or 充值额 任一满足）
        $orderMoney    = floatval(Db::name('shop_order')->where('aid', aid)->where('mid', $this->mid)->where('status', 3)->sum('totalprice'));
        $rechargeMoney = floatval(Db::name('recharge_order')->where('aid', aid)->where('mid', $this->mid)->where('status', 1)->sum('money'));
        if (!self::conditionMet($level, $orderMoney, $rechargeMoney)) {
            return $this->fail(2005, '不满足申请条件：' . self::conditionText($level, $orderMoney, $rechargeMoney));
        }
        $payMoney = floatval($level['apply_paymoney']);
        $ordernum = 'L' . date('ymdHis') . aid . random_int(1000, 9999);
        $title    = t('会员') . '升级-' . $level['name'];
        $data = [
            'aid'          => aid,
            'mid'          => $this->mid,
            'levelid'      => $levelid,
            'ordernum'     => $ordernum,
            'totalprice'   => $payMoney,
            'title'        => $title,
            'beforelevelid' => intval($member['levelid']),
            'platform'     => 'h5',
            'type'         => 0, // 0升级 1降级
            'createtime'   => time(),
        ];
        Db::startTrans();
        try {
            if ($payMoney > 0) {
                // 付费型：待支付，置效走存量支付链路（type='member_levelup'）
                $data['status'] = 0;
                $orderid = Db::name('member_levelup_order')->insertGetId($data);
                $payorderid = Payorder::createorder(aid, 0, $this->mid, 'member_levelup', $orderid, $ordernum, $title, $payMoney);
                Db::commit();
                $result = [
                    'orderid'    => intval($orderid),
                    'ordernum'   => $ordernum,
                    'payorderid' => intval($payorderid),
                    'pay_money'  => number_format($payMoney, 2, '.', ''),
                    'need_pay'   => 1,
                    'pay_url'    => '/pagesM/pay/pay?id=' . $payorderid, // 既有支付页（H5/小程序通用）
                ];
                $this->idempotencyStore($this->mid, $result, 'lvup');
                Log::record('[apiv1] 会员付费升级下单 mid=' . $this->mid . ' levelid=' . $levelid . ' payorderid=' . $payorderid, 'info');
                return $this->ok($result, '提交成功，请完成支付');
            }
            // 免费条件型：直接生效（复用存量置效方法：等级更新/审核判定/升级奖励全在内部）
            $data['status'] = 1;
            $orderid = Db::name('member_levelup_order')->insertGetId($data);
            Db::commit();
            $rs = Payorder::member_levelup_pay($orderid);
            $result = [
                'orderid'  => intval($orderid),
                'ordernum' => $ordernum,
                'need_pay' => 0,
                'done'     => 1,
            ];
            if (isset($rs['rewardmsg']) && $rs['rewardmsg'] !== '') {
                $result['reward_msg'] = $rs['rewardmsg'];
            }
            if (intval($level['apply_check']) == 1) {
                $result['need_check'] = 1;
                $result['notice'] = '已提交，请等待平台审核';
            }
            $this->idempotencyStore($this->mid, $result, 'lvup');
            Log::record('[apiv1] 会员免费升级 mid=' . $this->mid . ' levelid=' . $levelid . ' orderid=' . $orderid, 'info');
            return $this->ok($result, isset($result['need_check']) ? '已提交审核' : '升级成功');
        } catch (\think\Exception $e) {
            Db::rollback();
            Log::record('[apiv1] 会员升级失败 mid=' . $this->mid . ' levelid=' . $levelid . ' err=' . $e->getMessage(), 'error');
            return $this->fail(1500, '提交失败，请稍后重试', 500);
        }
    }

    // —————————————————— 内部方法 ——————————————————

    /** 申请条件是否满足（对齐存量 canapply 语义） */
    protected static function conditionMet($lv, $orderMoney, $rechargeMoney)
    {
        $needOrder = floatval($lv['apply_ordermoney']);
        $needRecharge = floatval($lv['apply_rechargemoney']);
        if ($needOrder <= 0 && $needRecharge <= 0) {
            return true; // 无条件
        }
        if ($needOrder > 0 && $orderMoney >= $needOrder) {
            return true;
        }
        if ($needRecharge > 0 && $rechargeMoney >= $needRecharge) {
            return true;
        }
        return false;
    }

    /** 申请条件文案 */
    protected static function conditionText($lv, $orderMoney, $rechargeMoney)
    {
        $needOrder = floatval($lv['apply_ordermoney']);
        $needRecharge = floatval($lv['apply_rechargemoney']);
        $parts = [];
        if ($needOrder > 0) {
            $parts[] = '累计消费满 ¥' . number_format($needOrder, 2, '.', '') . '（当前 ¥' . number_format($orderMoney, 2, '.', '') . '）';
        }
        if ($needRecharge > 0) {
            $parts[] = '累计充值满 ¥' . number_format($needRecharge, 2, '.', '') . '（当前 ¥' . number_format($rechargeMoney, 2, '.', '') . '）';
        }
        return $parts ? implode(' 或 ', $parts) : '无附加条件';
    }
}
