<?php
/**
 * 点大商城（www.diandashop.com） - 微信公众号小程序商城系统!
 * Copyright © 2020 山东点大网络科技有限公司 保留所有权利
 * =========================================================
 * 版本：V2
 * 授权主体：shop.guobaoyungou.cn
 * 授权域名：guobaoyungou.cn
 * 授权码：TZJcxBSGGdtDBIxFerKVJo
 * ----------------------------------------------
 * 您只能在商业授权范围内使用，不可二次转售、分发、分享、传播
 * 任何企业和个人不得对代码以任何目的任何形式的再发布
 * =========================================================
 */

namespace app\common;

use think\facade\Db;

/**
 * 表单订单公共业务逻辑
 * 处理表单订单的状态变更（通过/驳回/退款），供前后台控制器共用
 */
class Form
{
    /**
     * 处理单条表单订单的状态变更（通过或驳回）
     * @param array  $order     form_order 记录（状态变更前查出的原始数据）
     * @param int    $st        目标状态: 1=通过, 2=驳回
     * @param int    $istuikuan 驳回时是否退款 (1=是)
     * @param string|null $reason 驳回原因
     * @param array  $context   控制器上下文: bid, uid, mdid, reply_content
     * @return array ['status'=>1|0, 'msg'=>'']
     */
    public static function processStatusChange($aid,array $order, int $st, int $istuikuan=0, $reason = '', array $context = []): array
    {
        //驳回+退款
        if ($st == 2 && $istuikuan == 1) {
            $rs = self::handleRefund($order, $reason);
            if ($rs['status'] == 0) {
                return $rs;
            }
        }
        if ($st == 2) {
            //驳回
            $update = ['status' => $st, 'reason' => $reason];
            Db::name('form_order')->where('aid', $order['aid'])->where('id', $order['id'])->update($update);
            \app\common\System::plog('表单驳回' . $order['id']);
        } else {
            //通过
            $rs = self::handleApprove($order, $st, $context);
            if ($rs['status'] == 0) {
                return $rs;
            }
        }
        //审核结果通知
        self::sendNotification($order, $st, $reason);
        return ['status' => 1, 'msg' => ''];
    }

    /**
     * 驳回并退款处理：退款、扣除商户余额、回退佣金
     */
    private static function handleRefund(array $order, $reason): array
    {
        $order['totalprice'] = $order['money'];
        $rs = \app\common\Order::refund($order, $order['money'], $reason);
        if ($rs['status'] == 0) {
            return ['status' => 0, 'msg' => $rs['msg']];
        }
        if ($order['bid'] > 0) {
            //扣除商户余额
            $business_money = Db::name('business_moneylog')->where('bid', $order['bid'])
                ->where('ordernum', $order['ordernum'])
                ->where('type', 'form')
                ->value('money');
            if ($business_money > 0) {
                \app\common\Business::addmoney($order['aid'], $order['bid'], -$business_money, '表单退款 订单号：' . $order['ordernum'], false, 'form', $order['ordernum']);
            }
        }
        $update = [];
        $update['isrefund'] = 1;
        //回退已发放的佣金
        if ($order['is_send_commission'] == 1) {
            if ($order['parent1'] && $order['parent1commission'] > 0) {
                \app\common\Member::addcommission($order['aid'], $order['parent1'], $order['mid'], -$order['parent1commission'], t('下级') . '购买退款扣除', 1, 'form');
            }
            if ($order['parent2'] && $order['parent2commission'] > 0) {
                \app\common\Member::addcommission($order['aid'], $order['parent2'], $order['mid'], -$order['parent2commission'], t('下二级') . '购买退款扣除', 1, 'form');
            }
            $update['is_send_commission'] = 2; //是否发放分销佣金 2退回
        }
        Db::name('form_order')->where('aid', $order['aid'])->where('id', $order['id'])->update($update);
        \app\common\System::plog('表单退款' . $order['id']);
        return ['status' => 1, 'msg' => ''];
    }

    /**
     * 通过处理：发放佣金、同步核销、提交奖励、赠送积分/余额、选项积分
     */
    private static function handleApprove(array $order, int $st, array $context): array
    {
        $update = [];
        $update['status'] = $st;
        //发放佣金
        $update = array_merge($update, self::distributeCommissions($order));
        //后台确认表单同步核销 需求者：李笑
        Db::name('form_order')->where('aid', $order['aid'])->where('id', $order['id'])->update($update);

        //提交表单奖励
        //提交表单赠送积分/余额
        //赠送选项积分（暂单选选择）
        if (getcustom('form_option_givescore')) {
            //赠送选项积分（暂单选选择）
            if ($order['paystatus'] == 0) {
                $form = Db::name('form')->where('aid', $order['aid'])->where('id', $order['formid'])->field('id,content')->find();
                if ($form && $form['content']) {
                    //查询表设置的参数
                    $formcontent = json_decode($form['content'], true);
                    if ($formcontent) {
                        //查询选择的选项
                        foreach ($formcontent as $k => $v) {
                            if ($v['key'] == 'radio' || $v['key'] == 'selector') {
                                if (isset($order['form' . $k])) {
                                    $val = $order['form' . $k]; //获取选项值;
                                    $i = -1; //对应的序号
                                    if ($v['val2']) {
                                        foreach ($v['val2'] as $k2 => $v2) {
                                            if ($v2 == $val) {
                                                $i = $k2;
                                            }
                                        }
                                        unset($v2);
                                    }
                                    if ($i >= 0 && $v['val16']) {
                                        $givescore = $v['val16'][$i] ? $v['val16'][$i] : 0;
                                        if ($givescore > 0) {
                                            $res = \app\common\Member::addscore($order['aid'], $order['mid'], $givescore, $val . '赠送' . t('积分'));
                                            if ($res && $res['status'] == 1) {
                                                Db::name('form_order')->where('aid', $order['aid'])->where('id', $order['id'])->update(['issend_opscore' => 1, 'send_opscoretime' => time()]);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                        unset($v);
                    }
                }
            }
        }
        \app\common\System::plog('表单通过' . $order['id']);
        return ['status' => 1, 'msg' => ''];
    }

    /**
     * 发放分销佣金并记录佣金明细
     * @return array 需要合并进 form_order 更新数组的字段（is_send_commission）
     */
    private static function distributeCommissions(array $order): array
    {
        $update = [];
        if ($order && $order['commissionset'] != -1 && $order['is_send_commission'] == 0 && $order['isrefund'] == 0) {
            if ($order['parent1'] && $order['parent1commission'] > 0) {
                \app\common\Member::addcommission($order['aid'], $order['parent1'], $order['mid'], $order['parent1commission'], t('下级') . '购买奖励', 1, 'form');

                $commission_record1 = ['aid' => $order['aid'], 'mid' => $order['parent1'], 'frommid' => $order['mid'], 'orderid' => $order['id'], 'ogid' => $order['id'],
                    'type' => 'form', 'commission' => $order['parent1commission'], 'remark' => t('下级') . '购买奖励', 'createtime' => time(), 'status' => 1, 'endtime' => time()];
                //记录分销层级
                $commission_record1['proid'] = $order['formid'];
                $commission_record1['level'] = 1;
                $commission_record1['real_level'] = 1;
                Db::name('member_commission_record')->insert($commission_record1);
            }
            if ($order['parent2'] && $order['parent2commission'] > 0) {
                \app\common\Member::addcommission($order['aid'], $order['parent2'], $order['mid'], $order['parent2commission'], t('下二级') . '购买奖励', 1, 'form');

                $commission_record2 = ['aid' => $order['aid'], 'mid' => $order['parent2'], 'frommid' => $order['mid'], 'orderid' => $order['id'], 'ogid' => $order['id'],
                    'type' => 'form', 'commission' => $order['parent2commission'], 'remark' => t('下二级') . '购买奖励', 'createtime' => time(), 'status' => 1, 'endtime' => time()];
                //记录分销层级
                $commission_record2['proid'] = $order['formid'];
                $commission_record2['level'] = 2;
                $commission_record2['real_level'] = 2;
                Db::name('member_commission_record')->insert($commission_record2);
            }
            $update['is_send_commission'] = 1; //是否发放分销佣金
        }
        return $update;
    }

    /**
     * 审核结果通知（模板消息 + 订阅消息）
     */
    private static function sendNotification(array $order, int $st, $reason): void
    {
        //审核结果通知
        $tmplcontent = [];
        $tmplcontent['first'] = ($st == 1 ? '恭喜您的提交审核通过' : '抱歉您的提交未审核通过');
        $tmplcontent['remark'] = ($st == 1 ? '' : ($reason . '，')) . '请点击查看详情~';
        $tmplcontent['keyword1'] = $order['title'];
        $tmplcontent['keyword2'] = ($st == 1 ? '已通过' : '未通过');
        $tmplcontent['keyword3'] = date('Y年m月d日 H:i');
        $tempconNew = [];
        $tempconNew['thing9'] = $order['title'];
        $tempconNew['thing2'] = ($st == 1 ? '已通过' : '未通过');
        $tempconNew['time3'] = date('Y年m月d日 H:i');
        \app\common\Wechat::sendtmpl($order['aid'], $order['mid'], 'tmpl_shenhe', $tmplcontent, m_url('pagesA/form/formlog'), $tempconNew);
        //订阅消息
        $tmplcontent = [];
        $tmplcontent['thing8'] = $order['title'];
        $tmplcontent['phrase2'] = ($st == 1 ? '已通过' : '未通过');
        $tmplcontent['thing4'] = $reason;

        $tmplcontentnew = [];
        $tmplcontentnew['thing2'] = $order['title'];
        $tmplcontentnew['phrase1'] = ($st == 1 ? '已通过' : '未通过');
        $tmplcontentnew['thing5'] = $reason;
        \app\common\Wechat::sendwxtmpl($order['aid'], $order['mid'], 'tmpl_shenhe', $tmplcontentnew, 'pagesA/form/formlog', $tmplcontent);
    }
}
