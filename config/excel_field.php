<?php
// +----------------------------------------------------------------------
// | excel表头设置
// +----------------------------------------------------------------------

return [
    //产品列表
//    'ShopStock/index' => [
//        'name' => '录入库存记录',
//        'title' => [
//            '商品ID','商品名称','商品规格','变更库存','变更后剩余','变更时间'
//        ],
//        'field' => ['proid','name','ggname','stock','afterstock','createtime']
//    ],
    'ShopProductStockrecord/index' => [
        'name' => '库存记录',
        'title' => [
            '商品ID','商品名称','商品规格','变更库存','变更后剩余','变更时间'
        ],
        'field' => ['proid','name','ggname','stock','afterstock','createtime']
    ],
    'BusinessMoney/moneylog' => [
        'name' => '商家'.t('余额').'明细',
        'title' => [
            '商户名称','变更金额','变更后剩余','变更时间','备注'
        ],
        'field' => ['name','money','after','createtime','remark']
    ],
    'BusinessScore/adminscorelog' => [
        'name' => '平台'.t('积分').'明细',
        'title' => [
            'ID','变更数量','变更后剩余','变更时间','备注'
        ],
        'field' => ['id','score','after','createtime','remark']
    ],
    'PrizePool/send_log' => [
        'name' => '奖金池发放记录',
        'title' => [
            'ID','奖金池金额','发放总比例','总奖金','等级','等级比例','等级总奖金','等级人数','发放时间','发放类型'
        ],
        'field' => ['id','pool_num','send_bili','prize_total','level_name','level_bili','level_prize_total','member_count','createtime','send_type']
    ],
    'Express/index' => [
        'name' => '寄件列表',
        'title' => [
            'ID','货品信息','订单号','下单时间','快递公司','期望上门时间','寄件人','寄件联系电话','寄件地址','收货人','收货联系电话','收货地址','会员ID','会员昵称'
        ],
        'field' => ['id','cargo','ordernum','createtime','company','sm_time','sendManName','sendManMobile','sendManPrintAddr','recManName','recManMobile','recManPrintAddr','mid','nickname']
    ],

];
