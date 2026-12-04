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


namespace app\common\render;

class UserinfoComponent extends AbstractComponent
{
    protected function formatParams($params)
    {
        return $params;
    }

    protected function formatData($data, $params)
    {
        // 用户信息
        $userinfo = $data['userinfo'];
        // 用户等级
        $userLevel = $data['userlevel'];

        // 钱包列表
        $moneyList = [];
        // 余额
        if ($params['moneyshow']) {
            $moneyList[] = [
                'key' => 'money',
                'name' => t('余额'),
                'value' => $userinfo['money'],
                'url' => '/pagesExt/money/recharge'
            ];
        }
        // 佣金
        if ($params['commissionshow'] && !empty($userLevel['can_agent'])) {
            $moneyList[] = [
                'key' => 'commission',
                'name' => t('佣金'),
                'value' => $userinfo['commission'],
                'url' => '/pages/commission/index'
            ];
        }
        // Token（AI点数，画布工作台账本：member.ai_tokens）
        if (!isset($params['tokenshow']) || $params['tokenshow']) {
            $moneyList[] = [
                'key' => 'ai_tokens',
                'name' => t('AI点数'),
                'value' => $userinfo['ai_tokens'] ?? 0,
                'url' => 'url::' . (defined('PRE_URL') ? PRE_URL : '') . '/h5/photo/index.html'
            ];
        }
        // 积分
        if ($params['scoreshow']) {
            $moneyList[] = [
                'key' => 'score',
                'name' => t('积分'),
                'value' => $userinfo['score'],
                'url' => '/pagesExt/my/scorelog'
            ];
        }
        // 总积分
        if ($params['bscoreshow']) {
            $moneyList[] = [
                'key' => 'bscore',
                'name' => '总' . t('积分'),
                'value' => $userinfo['bscore'] + $userinfo['score'],
                'url' => '/pagesExt/my/bscore'
            ];
        }
        // 服务费
        if ($params['servicefeeshow'] && !isset($userinfo['service_fee'])) {
            $moneyList[] = [
                'key' => 'service_fee',
                'name' => t('服务费'),
                'value' => $userinfo['service_fee'],
                'url' => '/pagesB/service_fee/recharge'
            ];
        }
        // 优惠券
        if ($params['couponshow']) {
            $moneyList[] = [
                'key' => 'couponcount',
                'name' => t('优惠券'),
                'value' => $userinfo['couponcount'],
                'url' => '/pagesExt/coupon/mycoupon'
            ];
        }
        // 表单
        if ($params['formshow']) {
            $moneyList[] = [
                'key' => 'formcount',
                'name' => $params['formtext'],
                'value' => $userinfo['formcount'],
                'url' => '/pagesA/form/formlog?st=1'
            ];
        }
        // 贡献
        if (isset($userinfo['gongxian']) && $userinfo['gongxian'] >= 0) {
            $moneyList[] = [
                'key' => 'gongxian',
                'name' => t('贡献'),
                'value' => $userinfo['gongxian'],
                'url' => '/pagesExt/my/gongxianLog'
            ];
        }
        // 冻结佣金
        if ($params['xiaofeishow']) {
            $moneyList[] = [
                'key' => 'xiaofei_money',
                'name' => t('冻结佣金'),
                'value' => $userinfo['xiaofei_money'] ?? 0,
                'url' => '/pagesA/my/xiaofeimoneylog'
            ];
        }
        // 冻结账户
        if ($params['freezecreditshow']) {
            $moneyList[] = [
                'key' => 'freeze_credit',
                'name' => t('冻结账户'),
                'value' => $userinfo['freeze_credit'] ?? 0,
                'url' => '/pagesB/my/freezecreditlog'
            ];
        }
        // 贡献值
        if ($params['bonuspoolshow']) {
            $moneyList[] = [
                'key' => 'bonus_pool_money',
                'name' => t('贡献值'),
                'value' => $userinfo['bonus_pool_money'] ?? 0,
                'url' => '/pagesA/bonuspool/withdraw'
            ];
        }
        // 押金
        if ($userinfo['product_deposit_mode']) {
            $moneyList[] = [
                'key' => 'product_deposit',
                'name' => t('押金'),
                'value' => $userinfo['product_deposit'] ?? 0,
                'url' => '/pagesC/my/productdeposit'
            ];
        }
        // 信用额度
        if ($params['overdraftmoneyshow']) {
            $moneyList[] = [
                'key' => 'overdraft_money',
                'name' => t('信用额度'),
                'value' => $userinfo['overdraft_money'] ?? 0,
                'url' => '/pagesA/overdraft/detail'
            ];
        }
        // 提现积分
        if ($params['commissionwithdrawscoreshow']) {
            $moneyList[] = [
                'key' => 'commission_withdraw_score',
                'name' => t('提现积分'),
                'value' => $userinfo['commission_withdraw_score'] ?? 0,
                'url' => '/pagesB/my/commissionwithdrawscorelog'
            ];
        }
        // 银值
        if ($params['showsilvermoney']) {
            $moneyList[] = [
                'key' => 'silvermoney',
                'name' => t('银值'),
                'value' => $userinfo['silvermoney'] ?? 0,
                'url' => '/pagesB/my/silvermoneylog'
            ];
        }
        // 金值
        if ($params['showgoldmoney']) {
            $moneyList[] = [
                'key' => 'goldmoney',
                'name' => t('金值'),
                'value' => $userinfo['goldmoney'] ?? 0,
                'url' => '/pagesB/my/goldmoneylog'
            ];
        }
        // 红包
        if ($params['showinviteredpacket']) {
            $moneyList[] = [
                'key' => 'inviteredpacketnum',
                'name' => '红包',
                'value' => $userinfo['inviteredpacketnum'] ?? 0,
                'url' => '/pagesB/inviteredpacket/redpacketlist'
            ];
        }
        // 产品积分
        if ($params['shopscoreshow']) {
            $moneyList[] = [
                'key' => 'shopscore',
                'name' => t('产品积分'),
                'value' => $userinfo['shopscore'] ?? 0,
                'url' => '/pagesC/my/shopscorelog'
            ];
        }
        // 升级积分
        if ($params['upgradescoreshow']) {
            $moneyList[] = [
                'key' => 'upgradescore',
                'name' => $data['hoteltext']['升级积分'] ?? '',
                'value' => $userinfo['upgradescore'] ?? 0,
                'url' => '/pagesC/my/upgradescorelog'
            ];
        }
        // 抵扣金
        if ($params['dedamountshow']) {
            $moneyList[] = [
                'key' => 'dedamount',
                'name' => '抵扣金',
                'value' => $userinfo['dedamount'] ?? 0,
                'url' => '/pagesC/my/dedamountlog'
            ];
        }
        // 冻结资金
        if ($params['freezemoneyshow']) {
            $moneyList[] = [
                'key' => 'freezemoney',
                'name' => t('冻结资金'),
                'value' => $userinfo['freezemoney'] ?? 0,
                'url' => '/pagesC/my/freezemoneylog'
            ];
        }
        // 现金
        if ($params['xianjinshow']) {
            $moneyList[] = [
                'key' => 'xianjin',
                'name' => t('现金'),
                'value' => $userinfo['xianjin'] ?? 0,
                'url' => '/pagesD/my/xianjinlog'
            ];
        }
        // 冻结余额
        if ($params['cashbacklockshow']) {
            $moneyList[] = [
                'key' => 'cashback_lock',
                'name' => t('冻结余额'),
                'value' => $userinfo['cashback_lock'] ?? 0,
                'url' => '/pagesD/my/cashackLockLog'
            ];
        }

        // 冻结额度
        if ($params['scorelockshow']) {
            $moneyList[] = [
                'key' => 'new_score_lock',
                'name' => t('冻结额度'),
                'value' => $userinfo['new_score_lock'] ?? 0,
                'url' => '/pagesD/newscore/scoreLockLog'
            ];
        }

        // 押金
        if ($params['depositshow']) {
            $moneyList[] = [
                'key' => 'deposit_money',
                'name' => t('押金'),
                'value' => $userinfo['deposit_money'] ?? 0,
                'url' => '/pagesD/deposit/index?type=0'
            ];
        }
        // 金豆
        if ($params['goldbeanshow']) {
            $moneyList[] = [
                'key' => 'gold_bean',
                'name' => t('金豆'),
                'value' => $userinfo['gold_bean'] ?? 0,
                'url' => '/pagesD/goldbean/log'
            ];
        }
        // 红包
        if ($params['hongbaoshow']) {
            $moneyList[] = [
                'key' => 'hongbao',
                'name' => t('红包'),
                'value' => $userinfo['hongbao'] ?? 0,
                'url' => '/pagesD/hongbao/hongbaolog'
            ];
        }
        $userinfo['moneyList'] = $moneyList;

        // 其他钱包列表
        $otherMoneyList = [
            [
                'key' => 'money2',
                'name' => t('余额2'),
                'value' => $userinfo['money2'] ?? 0,
                'url' => '/pagesExt/othermoney/withdraw?type=money2'
            ],
            [
                'key' => 'money3',
                'name' => t('余额3'),
                'value' => $userinfo['money3'] ?? 0,
                'url' => '/pagesExt/othermoney/withdraw?type=money3'
            ],
            [
                'key' => 'money4',
                'name' => t('余额4'),
                'value' => $userinfo['money4'] ?? 0,
                'url' => '/pagesExt/othermoney/withdraw?type=money4'
            ],
            [
                'key' => 'money5',
                'name' => t('余额5'),
                'value' => $userinfo['money5'] ?? 0,
                'url' => '/pagesExt/othermoney/withdraw?type=money5'
            ],
            [
                'key' => 'frozen_money',
                'name' => t('冻结金额'),
                'value' => $userinfo['frozen_money'] ?? 0,
                'url' => '/pagesExt/othermoney/frozen_moneylog'
            ]
        ];
        $userinfo['otherMoneyList'] = $otherMoneyList;

        // 覆盖用户信息内容
        $data['userinfo'] = $userinfo;

        return $data;
    }
}