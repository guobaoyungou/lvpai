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
// | AI Token流水列表
// +----------------------------------------------------------------------
namespace app\controller\extend\ai;

use app\controller\Common;
use think\facade\View;
use think\facade\Db;

class AiToken extends Common
{
    public $provider = null;
    public function initialize()
    {
        parent::initialize();
        $provider = \ai\AiHelper::getProvider($this->aid,$this->bid);
        $this->provider = $provider;
    }

    public function token_log()
    {
        if(request()->isAjax()){
            $where = [['aid', '=', $this->aid]];
            if ($this->bid > 0) {
                $where[] = ['bid', '=', $this->bid];
            }else{
                if(input('?param.bid') && input('param.bid') !== ''){
                    $where[] = ['bid', '=', input('bid')];
                }
            }
            $page = input('page/d', 1);
            $limit = input('limit/d', 20);
            $list = Db::name('ai_token_log')
                ->where($where)
                ->order('id desc')
                ->page($page, $limit)
                ->select()
                ->toArray();
            $total = Db::name('ai_token_log')->where($where)->count();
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
            foreach ($list as $k=>$v) {
                $bname = Db::name('business')->where('id', $v['bid'])->value('name');
                $v['business_name'] = $bname;
                $v['type_text'] = $typeLabels[$v['type']] ?? $v['type'];
                $list[$k] = $v;
            }

            return json(['code' => 0, 'data' => $list, 'count' => $total]);
        }
        View::assign('bid', $this->bid);
        if($this->bid == 0){
            $blist = Db::name('business')->where('aid', $this->aid)->order('sort desc,id desc')->field('id,name')->select()->toArray();
            View::assign('blist',$blist);
        }

        return View::fetch();
    }
    public function del_token_log()
    {
        $ids = input('ids/a');
        if (empty($ids)) {
            $id = input('id/d', 0);
            if ($id) $ids = [$id];
        }
        if (empty($ids)) {
            return json(['status' => 0, 'msg' => '请选择要删除的数据']);
        }
        $where = [];
        $where[] = ['aid', '=', $this->aid];
        if ($this->bid > 0) {
            $where[] = ['bid', '=', $this->bid];
        }
        $where[] = ['id', 'in', $ids];
        Db::name('ai_token_log')
            ->where($where)
            ->delete();
        \app\common\System::plog('AI Token明细删除：'.implode(',', $ids));
        return json(['status' => 1, 'msg' => '删除成功']);
    }

    public function token_order()
    {
        if(request()->isAjax()){
            $where = [['aid', '=', $this->aid]];
            if ($this->bid > 0) {
                $where[] = ['bid', '=', $this->bid];
            }else{
                if(input('?param.bid') && input('param.bid') !== ''){
                    $where[] = ['bid', '=', input('bid')];
                }
            }
            $keyword = input('keyword');
            if ($keyword) {
                $where[] = ['package_name|ordernum', 'like', '%' . $keyword . '%'];
            }
            $page = intval(input('page/d', 1));
            $limit = intval(input('limit/d', 20));
            $list = Db::name('ai_token_order')
                ->where($where)
                ->order('id desc')
                ->page($page, $limit)
                ->select()
                ->toArray();
            $total = Db::name('ai_token_order')->where($where)->count();

            $statusMap = [0 => '待支付', 1 => '已支付', 2 => '已取消'];
            foreach ($list as $k=>$v) {
                $bname = Db::name('business')->where('id', $v['bid'])->value('name');
                $v['business_name'] = $bname;
                $v['status_text'] = $statusMap[$v['status']] ?? '未知';

                $list[$k] = $v;
            }
            return json(['code' => 0, 'data' => $list, 'count' => $total]);
        }
        View::assign('is_platform', $this->bid == 0 ? 1 : 0);
        if($this->bid == 0){
            $blist = Db::name('business')->where('aid', $this->aid)->order('sort desc,id desc')->field('id,name')->select()->toArray();
            View::assign('blist',$blist);
        }
        return View::fetch();
    }

    /**
     * 购买页面
     */
    public function purchase()
    {
        $aid = $this->aid;

        // 当前Token余额
        $tokens = 0;
        $balance = 0;
        if ($this->bid > 0) {
            $business = Db::name('business')
                ->where('aid', $aid)
                ->where('id', $this->bid)
                ->field('ai_tokens,money')
                ->find();
            $tokens = (int)($business['ai_tokens'] ?? 0);
            $balance = (float)($business['money'] ?? 0);
        }
        // 可用套餐
        $packages = Db::name('ai_token_package')
            ->where('aid', $aid)
            ->where('status', 1)
            ->order('sort desc, id desc')
            ->select()
            ->toArray();

        View::assign('tokens', $tokens);
        View::assign('balance', $balance);
//        View::assign('hasTrial', $hasTrial ? 1 : 0);
        View::assign('packages', $packages);
        return View::fetch();
    }

    /**
     * 直接使用商户余额购买流量包
     */
    public function buy()
    {
        $packageId = intval(input('post.package_id', 0));
        Db::startTrans();
        $result = \app\common\Business::buyTokenPackage($this->aid, $this->bid, $this->uid ?? 0, $packageId);
        if(!$result['status']){
            Db::rollBack();
            return json($result);
        }
        Db::commit();
        return json($result);

    }

    public function packages()
    {
        if(request()->isAjax()){
            $where = [['aid', '=', aid]];
            $keyword = input('keyword');
            if ($keyword) {
                $where[] = ['name', 'like', '%' . $keyword . '%'];
            }
            $list = Db::name('ai_token_package')
                ->where($where)
                ->order('sort desc, id desc')
                ->select()
                ->toArray();
            return json(['code' => 0, 'data' => $list, 'count' => count($list)]);
        }
        return View::fetch();
    }

    public function edit_package()
    {
        $id = input('id/d', 0);
        $info = [];
        if ($id) {
            $info = Db::name('ai_token_package')
                ->where('aid', aid)
                ->where('id', $id)
                ->find();
        }
        // 读取平台 Token 汇率和扣费倍数，供套餐定价参考
        $aiset = Db::name('ai_set')->where('aid', aid)->where('bid', 0)->find();
        View::assign('token_rate', (int)($aiset['token_rate'] ?? 1000));
        View::assign('token_multiplier', (float)($aiset['token_multiplier'] ?? 1.00));
        View::assign('info', $info);
        return View::fetch();
    }

    public function save_package()
    {
        $data = input('post.');
        $data['aid'] = aid;
        $data['createtime'] = time();

        if (!empty($data['id'])) {
            $id = $data['id'];
            unset($data['id']);
            Db::name('ai_token_package')
                ->where('aid', aid)
                ->where('id', $id)
                ->update($data);
        } else {
            Db::name('ai_token_package')->insert($data);
        }
        \app\common\System::plog('AI Token套餐管理');
        return json(['status' => 1, 'msg' => '保存成功', 'url' => (string)url('index')]);
    }

    public function del_package()
    {
        $ids = input('ids/a');
        if (empty($ids)) {
            $id = input('id/d', 0);
            if ($id) $ids = [$id];
        }
        if (empty($ids)) {
            return json(['status' => 0, 'msg' => '请选择要删除的套餐']);
        }
        Db::name('ai_token_package')
            ->where('aid', aid)
            ->where('id', 'in', $ids)
            ->delete();
        \app\common\System::plog('AI Token套餐删除');
        return json(['status' => 1, 'msg' => '删除成功']);
    }

    public function log()
    {
        if(request()->isAjax()){
            $where = [['aid', '=', $this->aid]];
            if ($this->bid > 0) {
                $where[] = ['bid', '=', $this->bid];
            }else{
                if(input('?param.bid') && input('param.bid') !== ''){
                    $where[] = ['bid', '=', input('bid')];
                }
            }
            if(input('id')){
                $where[] = ['id', '=', input('id')];
            }

            $page  = input('page/d', 1);
            $limit = input('limit/d', 20);
            $list  = Db::name('ai_log')
                ->where($where)
                ->order('id desc')
                ->page($page, $limit)
                ->select()
                ->toArray();
            $total = Db::name('ai_log')->where($where)->count();

            $field_names = [
                'name'      => '名称生成',
                'sellpoint' => '卖点生成',
                'pic'       => '主图生成',
                'pics'      => '图片组生成',
                'video'     => '视频生成',
                'agent_all' => '一键生成',
            ];

            foreach ($list as $k=>$v) {
                if($v['bid']>0){
                    $bname = Db::name('business')->where('id', $v['bid'])->value('name');
                }else{
                    $bname = '平台';
                }
                $v['business_name'] = $bname;
                $v['field_name']       = $field_names[$v['field_name']] ?? $v['field_name'];
                $v['createtime_text'] = date('Y-m-d H:i:s', $v['createtime']);
                $v['status_text']     = $v['status'] == 1 ? '成功' : '失败';
                // 是否有异步任务可追踪
                $v['is_async']        = !empty($v['task_id']);
                // 金额消耗（图片/视频）与Token消耗的展示文本
                $v['money_text'] = !empty($v['money_used']) ? '¥' . round($v['money_used'], 4) : '';
                $v['tokens_deducted'] = (!empty($v['charge_value']) && $v['charge_type'] === 'token') ? (int)$v['charge_value'] : 0;
                // 结果展示：文本直接显示；图片/视频解析为URL数组
                $html = '';
                if($v['model_type']=='text_model'){
                    $html .= '<div style="max-height:80px;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;" title="'.$v['result_text'].'">'.$v['result_text'].'</div>';
                } else if($v['model_type']=='image_model'){
                    $urls = explode(',',$v['result_urls']);
                    foreach ($urls as $url) {
                        $html .= '<div class="table-imgbox" onclick="previewImage(\''.$url.'\')"><img lay-src="'.$url.'" src="'.PRE_URL.'/static/admin/layui/css/modules/layer/default/loading-2.gif"></div>';
                    }
                } else if($v['model_type']=='video_model'){
                    $html .= '<video controls style="max-height:80px;width:140px;display:inline-block;margin-right:5px;vertical-align:middle" src="'.$v['result_urls'].'"></video>';
                } else {
                    $html .= '——';
                }
                $v['result_html'] = $html;
                $list[$k] = $v;
            }

            return json(['code' => 0, 'data' => $list, 'count' => $total]);
        }
        View::assign('is_platform', $this->bid == 0 ? 1 : 0);
        if($this->bid == 0){
            $blist = Db::name('business')->where('aid', $this->aid)->order('sort desc,id desc')->field('id,name')->select()->toArray();
            $blist = array_merge([['id' => 0, 'name' => '平台']], $blist);
            View::assign('blist',$blist);
        }
        return View::fetch();
    }

    public function del_log()
    {
        $ids = input('ids/a');
        if (empty($ids)) {
            $id = input('id/d', 0);
            if ($id) $ids = [$id];
        }
        if (empty($ids)) {
            return json(['status' => 0, 'msg' => '请选择要删除的数据']);
        }
        $where = [];
        $where[] = ['aid', '=', $this->aid];
        if ($this->bid > 0) {
            $where[] = ['bid', '=', $this->bid];
        }
        $where[] = ['id', 'in', $ids];
        Db::name('ai_log')
            ->where($where)
            ->delete();
        \app\common\System::plog('AI请求记录删除：'.implode(',', $ids));
        return json(['status' => 1, 'msg' => '删除成功']);
    }

    /**
     * AI请求记录详情
     */
    public function detail()
    {
        $id = input('id/d', 0);
        if (!$id) {
            return '参数错误';
        }
        $where = [['aid', '=', $this->aid]];
        if ($this->bid > 0) {
            $where[] = ['bid', '=', $this->bid];
        }
        $where[] = ['id', '=', $id];
        $info = Db::name('ai_log')->where($where)->find();
        if (empty($info)) {
            return '记录不存在';
        }
        // 商户名
        if ($info['bid'] > 0) {
            $info['business_name'] = Db::name('business')->where('id', $info['bid'])->value('name');
        } else {
            $info['business_name'] = '平台';
        }
        // 类型标签
        $fieldNames = [
            'name'      => '名称生成',
            'sellpoint' => '卖点生成',
            'pic'       => '主图生成',
            'pics'      => '图片组生成',
            'video'     => '视频生成',
            'agent_all' => '一键生成',
        ];
        $info['field_name_text'] = $fieldNames[$info['field_name']] ?? $info['field_name'];
        // 时间
        $info['createtime_text'] = date('Y-m-d H:i:s', $info['createtime']);
        // 金额/Token
        $info['money_text'] = !empty($info['money_used']) ? '¥' . round($info['money_used'], 4) : '';
        $info['tokens_deducted'] = (!empty($info['charge_value']) && $info['charge_type'] === 'token') ? (int)$info['charge_value'] : 0;
        // 结果URLs数组（图片模型）
        if ($info['model_type'] === 'image_model' && !empty($info['result_urls'])) {
            $info['result_urls_arr'] = explode(',', $info['result_urls']);
        }
        View::assign('info', $info);
        return View::fetch();
    }
}
