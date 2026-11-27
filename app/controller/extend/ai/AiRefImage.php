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
// | AI 参考图选择 & 生成弹窗页面
// +----------------------------------------------------------------------
namespace app\controller\extend\ai;

use app\controller\Common;
use think\facade\View;
use think\facade\Db;

class AiRefImage extends Common
{
    public function initialize()
    {
        parent::initialize();
    }

    /**
     * 逐字段生成弹窗
     */
    public function promptDialog()
    {
        $fieldType = input('fieldType', 'pic');
        $isText = in_array($fieldType, ['name', 'sellpoint']) ? 1 : 0;

        // 根据当前配置的模型从 config.php 读取最大输出张数 + 是否支持参考图 + 参考图上限
        $maxImages = 4; // 兜底
        $supportsRef = true; // 兜底：默认显示参考图上传，向后兼容
        $maxRefImages = 0; // 兜底：不限制
        $refImgRequire = ''; // 兜底：无参考图尺寸要求
        if (!$isText ) {
            $aiConfig = \ai\AiHelper::getConfig($this->aid, $this->bid);
            // 图片/视频分别取对应模型配置（视频不再误用 image_model）
            $modelId = ($fieldType == 'video')
                ? ($aiConfig['video_model'] ?? '')
                : ($aiConfig['image_model'] ?? '');
            if ($modelId) {
                $cfgPath = root_path() . 'extend/ai/bailian/config.php';
                if (file_exists($cfgPath)) {
                    $models = include $cfgPath;
                    if($fieldType=='video'){
                        $models = $models['video'];
                    }else{
                        $models = $models['image'];
                    }
                    foreach ($models as $m) {
                        if (($m['id'] ?? '') === $modelId) {
                            $maxImages = (int)($m['max_images'] ?? 1);
                            $supportsRef = !empty($m['ref_images']);
                            $maxRefImages = (int)($m['max_ref_images'] ?? 0);
                            $refImgRequire = $m['ref_img_require'] ?? '';
                            break;
                        }
                    }
                }
            }
        }

        // 商户：查询 Token 余额
        $tokens = 0;
        if ($this->bid > 0) {
            $tokens = (int)Db::name('business')
                ->where('aid', $this->aid)
                ->where('id', $this->bid)
                ->value('ai_tokens');
        }
        View::assign('tokens', $tokens);

        View::assign('fieldType', $fieldType);
        View::assign('isText', $isText);
        View::assign('maxImages', max(1, $maxImages));
        View::assign('supportsRef', $supportsRef);
        View::assign('maxRefImages', $maxRefImages);
        View::assign('refImgRequire', $refImgRequire);
        return View::fetch();
    }

    /**
     * 一键生成全部弹窗
     */
    public function generateAllDialog()
    {
        return View::fetch('all_dialog');
    }

    /**
     * 参考图选择器
     */
    public function picker()
    {
        return View::fetch();
    }
}
