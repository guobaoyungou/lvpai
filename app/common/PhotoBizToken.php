<?php
// +----------------------------------------------------------------------
// | AI照相馆 — 商户 Token 账本助手（photo 模块计费主体=商户）
// +----------------------------------------------------------------------
// | 业务口径（2026-12-02 主人钦定）：C 端用户按次付费（付钱），
// | 生成成本由商户（photo_order.bid）承担，消费/退回商户 business.ai_tokens。
// | 并发安全：事务 + 行锁 + 扣前余额校验，余额不足拒绝（不允许欠账）；
// | 流水：ddwx_ai_token_log（type=consume_photo / refund_photo，module=ot_template，
// |       ref_id=orderId，task_id=ordernum 可追溯）；
// | bid<=0 或商户无行 → 平台自营，0 成本放行（不扣不退不记流水）。
// | 参照：ApiSelfieWebhook::businessConsumeToken/businessRefundToken 同款模式。
// +----------------------------------------------------------------------
namespace app\common;

use think\facade\Db;

class PhotoBizToken
{
    /**
     * 商户 Token 扣减（下单预扣，task_id=ordernum 幂等追溯）
     * @param int    $aid    租户
     * @param int    $bid    商户（photo_order.bid）
     * @param int    $cost   本次消耗点数（正数）
     * @param string $taskId 订单号（幂等键）
     * @param string $remark 流水备注
     * @param int    $refId  关联 photo_order.id
     * @return array ['status'=>1,'msg'=>'','after'=>扣后余额] | ['status'=>0,'msg'=>失败原因]
     */
    public static function consume($aid, $bid, $cost, $taskId, $remark = '', $refId = 0)
    {
        $aid = intval($aid); $bid = intval($bid); $cost = intval($cost);
        if ($cost <= 0) return ['status' => 1, 'msg' => '', 'after' => 0];
        if ($bid <= 0) return ['status' => 1, 'msg' => '', 'after' => 0]; // 平台自营无商户账户，0 成本放行
        Db::startTrans();
        try {
            $b = Db::name('business')->where('aid', $aid)->where('id', $bid)->lock(true)->find();
            if (!$b) {
                Db::rollback();
                return ['status' => 1, 'msg' => '', 'after' => 0]; // 商户行缺失等同平台自营，0 成本放行
            }
            $current = intval(isset($b['ai_tokens']) ? $b['ai_tokens'] : 0);
            if ($current < $cost) {
                Db::rollback();
                return ['status' => 0, 'msg' => '商户「' . trim((string)$b['name']) . '」的AI点数余额不足（当前余额 ' . $current . ' 点，本次需 ' . $cost . ' 点）'];
            }
            Db::name('business')->where('aid', $aid)->where('id', $bid)->dec('ai_tokens', $cost)->update();
            Db::name('ai_token_log')->insert([
                'aid' => $aid, 'bid' => $bid, 'tokens' => -$cost, 'after' => $current - $cost,
                'type' => 'consume_photo', 'module' => 'ot_template', 'ref_id' => intval($refId),
                'remark' => mb_substr($remark, 0, 120), 'task_id' => mb_substr((string)$taskId, 0, 64),
                'task_status' => '', 'ai_log_id' => 0, 'createtime' => time(),
            ]);
            Db::commit();
            return ['status' => 1, 'msg' => '', 'after' => $current - $cost];
        } catch (\Throwable $e) {
            Db::rollback();
            writeLog('photo biz consume token fail: ' . $e->getMessage(), 'photo');
            return ['status' => 0, 'msg' => 'Token扣减异常，请稍后再试'];
        }
    }

    /**
     * 商户 Token 退回（生成失败/退款补偿；与扣减同一流水体系）
     * bid<=0 或商户无行 → 无账可退，直接放行。
     * @return array ['status'=>1,'msg'=>''] | ['status'=>0,'msg'=>失败原因]
     */
    public static function refund($aid, $bid, $cost, $taskId, $remark = '', $refId = 0)
    {
        $aid = intval($aid); $bid = intval($bid); $cost = intval($cost);
        if ($cost <= 0) return ['status' => 1, 'msg' => ''];
        if ($bid <= 0) return ['status' => 1, 'msg' => ''];
        Db::startTrans();
        try {
            $b = Db::name('business')->where('aid', $aid)->where('id', $bid)->lock(true)->find();
            if (!$b) {
                Db::rollback();
                return ['status' => 1, 'msg' => ''];
            }
            $current = intval(isset($b['ai_tokens']) ? $b['ai_tokens'] : 0);
            Db::name('business')->where('aid', $aid)->where('id', $bid)->inc('ai_tokens', $cost)->update();
            Db::name('ai_token_log')->insert([
                'aid' => $aid, 'bid' => $bid, 'tokens' => $cost, 'after' => $current + $cost,
                'type' => 'refund_photo', 'module' => 'ot_template', 'ref_id' => intval($refId),
                'remark' => mb_substr($remark, 0, 120), 'task_id' => mb_substr((string)$taskId, 0, 64),
                'task_status' => '', 'ai_log_id' => 0, 'createtime' => time(),
            ]);
            Db::commit();
            return ['status' => 1, 'msg' => ''];
        } catch (\Throwable $e) {
            Db::rollback();
            writeLog('photo biz refund token fail: ' . $e->getMessage(), 'photo');
            return ['status' => 0, 'msg' => 'Token退回异常'];
        }
    }

    /** 商户当前余额（商户无行/平台自营返回 0） */
    public static function balance($aid, $bid)
    {
        $bid = intval($bid);
        if ($bid <= 0) return 0;
        return intval(Db::name('business')->where('aid', intval($aid))->where('id', $bid)->value('ai_tokens'));
    }
}
