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

namespace app\custom;

use think\facade\Db;
use think\facade\Log;

/**
 * 分红类定制功能
 */
class FenhongCustom
{
    /***********************市场统筹奖 s*********************************/
    //记录会员的团队业绩
    public static function writeteamYeji($aid,$mid,$orderid){
        }

    //结算业绩统筹奖
    public function yeji_bonus($set,$is_test=0){
        }
    //记录结余业绩
    public function add_yeji_remain($aid,$mid,$yeji_remain=0,$yeji_remain_baodan=0,$date_str='',$pid=0){
        }

    public function get_member_yeji($sysset,$mid){
        }
    /***********************市场统筹奖 e*********************************/
}