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

// +----------------------------------------------------------------------
// | AI Token钱包 — uniapp adminExt API
// +----------------------------------------------------------------------
namespace app\controller\extend\ai;

use think\facade\Db;
use app\controller\ApiAdmin;


class ApiAdminAiToken extends ApiAdmin
{

    /**
     * 获取可用套餐列表
     */
    public function packages()
    {
        $list = Db::name('ai_token_package')
            ->where('aid', aid)
            ->where('status', 1)
            ->order('sort desc, id desc')
            ->select()
            ->toArray();
        $tokens = 0;
        if ($this->user['bid'] > 0) {
            $tokens = (int)Db::name('business')
                ->where('aid', aid)
                ->where('id', $this->user['bid'])
                ->value('ai_tokens');
        }
        return json(['status' => 1, 'data' => $list,'ai_tokens'=>$tokens]);
    }

    /**
     * 创建购买订单（在线支付）
     */
    public function createOrder()
    {
        $packageId = intval(input('post.package_id', 0));
        if ($packageId <= 0) {
            return json(['status' => 0, 'msg' => '请选择套餐']);
        }

        $package = Db::name('ai_token_package')
            ->where('aid', aid)
            ->where('id', $packageId)
            ->where('status', 1)
            ->find();
        if (empty($package)) {
            return json(['status' => 0, 'msg' => '套餐不存在或已下架']);
        }

        $ordernum = \app\common\Common::generateOrderNo(aid);

        $orderData = [
            'aid'          => aid,
            'bid'          => $this->user['bid'],
            'uid'          => $this->uid ?? 0,
            'package_id'   => $package['id'],
            'package_name' => $package['name'],
            'tokens'       => $package['tokens'],
            'price'        => $package['price'],
            'ordernum'     => $ordernum,
            'status'       => 0,
            'createtime'   => time(),
        ];
        $oid = Db::name('ai_token_order')->insertGetId($orderData);

        $payorderid = \app\model\Payorder::createorder(
            aid,
            $this->user['bid'],
            mid,
            'ai_token',
            $oid,
            $ordernum,
            'AI Token套餐: ' . $package['name'],
            $package['price'],
            0
        );

        Db::name('ai_token_order')
            ->where('id', $oid)
            ->update(['payorderid' => $payorderid]);

        return json([
            'status' => 1,
            'data'   => [
                'payorderid' => $payorderid,
                'oid'        => $oid,
                'ordernum'   => $ordernum,
            ],
            'msg' => '订单已创建',
        ]);
    }

    /**
     * 商户余额直接兑换（跳过支付流程）
     */
    public function buy()
    {
        $packageId = intval(input('post.package_id', 0));
        Db::startTrans();
        $result = \app\common\Business::buyTokenPackage(aid, $this->user['bid'], $this->uid ?? 0, $packageId);
        if(!$result['status']){
            Db::rollBack();
            return json($result);
        }
        Db::commit();
        return json($result);
    }

    /**
     * 购买记录列表
     */
    public function orderList()
    {
        $where = [['aid', '=', aid]];
        $where[] = ['bid', '=', $this->user['bid']];
        $page = intval(input('pagenum/d', 1));
        $list = Db::name('ai_token_order')
            ->where($where)
            ->order('id desc')
            ->page($page, 20)
            ->select()
            ->toArray();
        return json(['status' => 1, 'data' => $list]);
    }

    /**
     * Token流水列表
     */
    public function tokenLog()
    {
        $where = [['aid', '=', aid]];
        $where[] = ['bid', '=', $this->user['bid']];
        $page = intval(input('pagenum/d', 1));
        $list = Db::name('ai_token_log')
            ->where($where)
            ->order('id desc')
            ->page($page, 20)
            ->select()
            ->toArray();
        $typeLabels = [
            'recharge' => '购买套餐',
            'trial' => '试用赠送',
            'name' => '名称生成',
            'sellpoint'  => '卖点生成',
            'pic' => '主图生成',
            'pics'  => '图片组生成',
            'video' => '视频生成',
            'agent' => '一键生成',
            'refund_pic' => '主图退款',
            'refund_pics' => '图片组退款',
            'refund_video' => '视频退款',
        ];
        foreach ($list as &$value) {
            $value['type'] = $typeLabels[$value['type']];
        }
        return json(['status' => 1, 'data' => $list]);
    }
}
