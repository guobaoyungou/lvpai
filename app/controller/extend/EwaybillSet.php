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


namespace app\controller\extend;

use think\facade\View;
use think\facade\Db;
use app\controller\Common;

class EwaybillSet extends Common
{
    public function index(){
        $info = Db::name('ewaybill_set')->where('aid', aid)->where('bid',bid)->find();
        if (!$info) {
            $data                       = [];
            $data['aid']                = aid;
            $data['bid']                = bid;
            $data['print_shop_content'] = implode(',', ['shop_alias', 'guige_name']);
            $data['createtime']         = time();
            Db::name('ewaybill_set')->insertGetId($data);
            $info = Db::name('ewaybill_set')->where('aid', aid)->where('bid',bid)->find();
        }
        $info['print_shop_content'] = explode(',', $info['print_shop_content']);
        View::assign('info', $info);
        return View::fetch();
    }

    public function save(){
        $info = input('post.info/a');
        if ($info['print_shop_content']) {
            $info['print_shop_content'] = implode(',', $info['print_shop_content']);
        }else{
            $info['print_shop_content'] = '';
        }
        if(empty($info['account_id'])){
            return json(['status'=>0,'msg'=>'请输入用户ID']);
        }
        if(empty($info['account_secret'])){
            return json(['status'=>0,'msg'=>'请输入API KEY']);
        }
        Db::name('ewaybill_set')->where('aid', aid)->where('bid',bid)->update($info);
        \app\common\System::plog('电子面单设置');
        return json(['status' => 1, 'msg' => '保存成功']);
    }
}