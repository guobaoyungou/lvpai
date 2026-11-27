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
// | AI通用生成模块 — 管理端配置
// +----------------------------------------------------------------------
namespace app\controller\extend\ai;

use app\controller\Common;
use think\facade\View;
use think\facade\Db;

class AiSet extends Common
{
    public function initialize()
    {
        parent::initialize();
        // 商户仅可访问 businessSet/saveBusinessSet，其余方法仅平台可访问
        $action = request()->action();
        if (bid > 0 && !in_array($action, ['businessSet', 'saveBusinessSet'])) {
            showmsg('无访问权限');
        }
        if (bid <= 0) {
            // 首次进入设置时自动导入配置文件中的模型（已有模型则跳过）
            $models = \ai\AiFactory::getAvailableModels(aid, 'bailian');
            if (empty($models)) {
                \app\controller\extend\ai\AiModel::importFromConfig(aid);
            }
        }
    }

    /**
     * 配置页面
     */
    public function index()
    {
        $info = Db::name('ai_set')->where('aid', aid)->where('bid', 0)->find();
        if (empty($info)) {
            $info = [
                'provider'          => 'bailian',
                'api_key'           => '',
                'billing_mode'      => 'paygo',
                'text_model'        => 'qwen3.7-max',
                'image_model'       => 'wan2.6-t2i',
                'video_model'       => 'wan2.7-t2v',
                'status'            => 1,
                'enable_field'      => 'all',
                'token_rate'        => 1000,
                'token_multiplier'  => 1.00,
            ];
        }
        $provider = $info['provider'] ?? 'bailian';
        $models = \ai\AiFactory::getAvailableModels(aid,$provider);

        $info['enable_field'] = explode(',',$info['enable_field']);
        View::assign('info', $info);
        View::assign('models', $models);
        View::assign('current_provider', $provider);
        return View::fetch();
    }

    /**
     * 保存配置（平台全局配置，bid=0）
     */
    public function save()
    {
        $info = input('post.info/a');
        if (empty($info) || empty($info['api_key'])) {
            return json(['status' => 0, 'msg' => 'API Key 不能为空']);
        }
        $info['enable_field'] = $info['enable_field']?implode(',',$info['enable_field']):'';
        // 计费模式仅允许 paygo / tokenplan
        if (!in_array($info['billing_mode'] ?? 'paygo', ['paygo', 'tokenplan'])) {
            $info['billing_mode'] = 'paygo';
        }
        // 汇率/倍数限定范围
        $info['token_rate']       = max(1, intval($info['token_rate'] ?? 1000));
        $info['token_multiplier'] = max(0.01, (float)($info['token_multiplier'] ?? 1.00));

        $info['updatetime'] = time();

        $setinfo = Db::name('ai_set')->where('aid', aid)->where('bid', 0)->find();
        if ($setinfo) {
            Db::name('ai_set')->where('aid', aid)->where('bid', 0)->update($info);
        } else {
            $info['aid'] = aid;
            $info['bid'] = 0;
            $info['createtime'] = time();
            Db::name('ai_set')->insert($info);
        }
        \app\common\System::plog('AI通用生成模块配置');
        return json(['status' => 1, 'msg' => '保存成功', 'url' => (string)url('index')]);
    }

    /**
     * 商户端 AI 参数设置（仅模型选择）
     */
    public function businessSet()
    {
        if (bid <= 0) showmsg('仅商户可访问');

        $aid = aid;
        // 读取商户自己的 ai_set 记录（bid=商户ID）
        $info = Db::name('ai_set')
            ->where('aid', $aid)
            ->where('bid', bid)
            ->find();
        if (empty($info)) {
            $info = [
                'text_model'  => '',
                'image_model' => '',
                'video_model' => '',
            ];
        }

        $models = \ai\AiFactory::getAvailableModels($aid, 'bailian');

        // 平台 Token 汇率和扣费倍数，后端算好单价标签
        $aiset = Db::name('ai_set')->where('aid', $aid)->where('bid', 0)->find();
        $tokenRate       = (int)($aiset['token_rate'] ?? 1000);
        $tokenMultiplier = (float)($aiset['token_multiplier'] ?? 1.00);

        foreach (['text', 'image', 'video'] as $t) {
            foreach ($models[$t] as $k => $m) {
                $cv = (float)($m['charge_value'] ?? 0);
                if ($t === 'text') {
                    // 文本模型按API实际token×官方定价换算，这里展示参考（按2000输出token估算）
                    $inPrice  = (float)($m['input_price'] ?? 0);
                    $outPrice = (float)($m['output_price'] ?? 0);
                    if ($outPrice > 0) {
                        $estYuan = (500 * $inPrice + 2000 * $outPrice) / 1000000;
                        $tokens  = (int)round($estYuan * $tokenRate * $tokenMultiplier);
                        $models[$t][$k]['cost_label'] = '≈' . $tokens . ' Token/次' ;
                    } else {
                        $models[$t][$k]['cost_label'] = '';
                    }
                } elseif ($t === 'image') {
                    $tokens = (int)round($cv * $tokenRate * $tokenMultiplier);
                    $models[$t][$k]['cost_label'] = '≈'.$tokens . ' Token/张';
                } else {
                    $tokens = (int)round($cv * $tokenRate * $tokenMultiplier);
                    $models[$t][$k]['cost_label'] = '≈'.$tokens . ' Token/秒';
                }
            }
        }
        // 平台的配置
        $plate_set = Db::name('ai_set')->where('aid',aid)->where('bid',0)->where('status',1)->find();
        $enable_field = !empty($plate_set['enable_field'])?explode(',',$plate_set['enable_field']):[];
        $text_tip_field = [];
        $image_top_field = [];
        if(in_array('all',$enable_field) || in_array('name',$enable_field)){
            $text_tip_field[] = '名称';
        }
        if(in_array('all',$enable_field) || in_array('sellpoint',$enable_field)){
            $text_tip_field[] = '卖点';
        }
        if(in_array('all',$enable_field) || in_array('pic',$enable_field)){
            $image_top_field[] = '主图';
        }
        if(in_array('all',$enable_field) || in_array('pics',$enable_field)){
            $image_top_field[] = '图片组';
        }
        $image_top_field = implode('/', $image_top_field);
        View::assign('image_top_field', $image_top_field);

        $text_tip_field = implode('/', $text_tip_field);
        View::assign('text_tip_field', $text_tip_field);


        View::assign('info', $info);
        View::assign('models', $models);
        View::assign('enable_field', $enable_field);
        return View::fetch('business_set');
    }

    /**
     * 商户端保存 AI 模型选择
     */
    public function saveBusinessSet()
    {
        if (bid <= 0) return json(['status' => 0, 'msg' => '仅商户可操作']);

        $aid = aid;
        $textModel  = input('post.text_model/s', '');
        $imageModel = input('post.image_model/s', '');
        $videoModel = input('post.video_model/s', '');

        $existing = Db::name('ai_set')
            ->where('aid', $aid)
            ->where('bid', bid)
            ->find();

        $data = [
            'text_model'  => $textModel,
            'image_model' => $imageModel,
            'video_model' => $videoModel,
            'updatetime'  => time(),
        ];

        if ($existing) {
            Db::name('ai_set')
                ->where('aid', $aid)
                ->where('bid', bid)
                ->update($data);
        } else {
            $data['aid']        = $aid;
            $data['bid']        = bid;
            $data['status']     = 1;
            $data['createtime'] = time();
            Db::name('ai_set')->insert($data);
        }

        \app\common\System::plog('商户AI模型选择更新, bid=' . bid);
        return json(['status' => 1, 'msg' => '保存成功']);
    }

    /**
     * 测试API连通性
     */
    public function testConnection()
    {
        $aid = aid;
        $provider = \ai\AiHelper::getProvider($aid);

        if (!$provider) {
            return json(['status' => 0, 'msg' => 'AI 提供商未配置或已停用']);
        }
        $result = $provider->checkConnection();
        return json($result);
    }
}
