<?php
/**
 * 创作应用 · 应用管理（「创作 → 应用」）
 * ============================================================
 * 数据表：ddwx_photo_app（应用注册，aid+code 唯一）、ddwx_photo_analysis（分析记录）
 * 首个应用：形象分析改造（code=analysis）——设置页维护开关/出图价/分析限次/
 *          视觉模型/5 版风格（风格 prompt 同步回写 5 条隐藏 photo_template）。
 * 视图：app/view/photo_app/{index,settings,analysis_list}.html（layui 后台范式）
 * 菜单：app/common/Menu.php「创作」分组 →「应用」
 * ============================================================
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;
use app\common\PhotoAppAnalysis;

class PhotoApp extends Common
{
    /** 应用状态文案 */
    protected $STATUS_TEXT = [0 => '停用', 1 => '启用'];

    /** 应用列表 */
    public function index()
    {
        if (request()->isAjax()) {
            $where = [['aid', '=', aid], ['isdel', '=', 0]];
            if (input('param.keyword')) $where[] = ['name', 'like', '%' . input('param.keyword') . '%'];
            $list = Db::name('photo_app')->where($where)->order('sort desc,id asc')->limit(100)->select()->toArray();
            $count = Db::name('photo_app')->where($where)->count();
            foreach ($list as &$row) {
                $row['analysis_count'] = Db::name('photo_analysis')->where('aid', aid)->where('app_code', $row['code'])->where('isdel', 0)->count();
                $row['setting_ok'] = $row['code'] === PhotoAppAnalysis::CODE && PhotoAppAnalysis::getStyles(aid) ? 1 : ($row['code'] === PhotoAppAnalysis::CODE ? 0 : 1);
            }
            unset($row);
            return json(['code' => 0, 'msg' => '查询成功', 'count' => $count, 'data' => $list]);
        }
        return View::fetch();
    }

    /**
     * 形象分析改造 · 应用设置（整页表单，单行记录 code=analysis）
     */
    public function settings()
    {
        $app = PhotoAppAnalysis::getApp(aid);
        if (!$app) {
            // 种子 SQL 未执行时兜底建行（默认停用，运营在页面启用）
            $id = Db::name('photo_app')->insertGetId([
                'aid' => aid, 'bid' => 0, 'code' => PhotoAppAnalysis::CODE,
                'name' => '形象分析改造 · AI私人造型师',
                'subtitle' => '一张自拍，看懂自己的脸型、气质与风格',
                'description' => '上传一张正面自拍，AI 完成人脸特征、气质风格与形象问题分析，输出专属改造方案和 5 版风格效果图参考。分析免费，效果图按次付费。',
                'cover' => '', 'settings' => json_encode(PhotoAppAnalysis::$defaults, JSON_UNESCAPED_UNICODE),
                'status' => 0, 'sort' => 100, 'createtime' => time(), 'updatetime' => time(),
            ]);
            $app = PhotoAppAnalysis::getApp(aid);
            $app['id'] = $id;
        }
        $info = [
            'id' => intval($app['id']), 'name' => $app['name'], 'subtitle' => $app['subtitle'],
            'description' => $app['description'], 'cover' => $app['cover'], 'cover_url' => $app['cover'] ? PRE_URL . '/' . ltrim($app['cover'], '/') : '',
            'status' => intval($app['status']), 'sort' => intval($app['sort']),
            'price' => floatval($app['settings']['price']),
            'free_daily_limit' => intval($app['settings']['free_daily_limit']),
            'vision_model_id' => (string)$app['settings']['vision_model_id'],
        ];
        // 风格清单：settings.styles 与隐藏模板行合并（封面/工作流状态供运营核对）
        $styles = PhotoAppAnalysis::getStyles(aid);
        foreach ($styles as &$s) {
            $tpl = Db::name('photo_template')->where('aid', aid)->where('id', $s['template_id'])->find();
            $params = $tpl ? json_decode((string)$tpl['params_map'], true) : null;
            $s['prompt_tpl'] = is_array($params) && isset($params['prompt']) ? (string)$params['prompt'] : '';
            $s['workflow_empty'] = $s['workflow_id'] === '' ? 1 : 0;
        }
        unset($s);
        // 视觉模型候选：启用的文本类模型（qwen-vl 系列在工作台模型管理注册后自动出现）
        $models = Db::name('ai_model')->where('aid', aid)->where('status', 1)->order('sort desc,id asc')
            ->field('model_id,name,type')->limit(300)->select()->toArray();
        View::assign('info', $info);
        View::assign('styles', $styles);
        View::assign('models', $models);
        return View::fetch();
    }

    /**
     * 保存应用设置（fail-closed 边界校验；风格 prompt 同步回写模板 params_map）
     */
    public function saveSettings()
    {
        $info = input('post.info/a', []);
        if (!is_array($info)) return json(['status' => 0, 'msg' => '参数错误']);
        $name = mb_substr(trim((string)(isset($info['name']) ? $info['name'] : '')), 0, 60);
        if ($name === '') return json(['status' => 0, 'msg' => '请填写应用名称']);
        $app = PhotoAppAnalysis::getApp(aid);
        if (!$app) return json(['status' => 0, 'msg' => '应用不存在，请先执行预置 SQL']);

        $settings = $app['settings'];
        $settings['price'] = max(0, min(9999, floatval(isset($info['price']) ? $info['price'] : 0)));
        $settings['free_daily_limit'] = intval(max(1, min(100, intval(isset($info['free_daily_limit']) ? $info['free_daily_limit'] : 10))));
        $settings['vision_model_id'] = mb_substr(trim((string)(isset($info['vision_model_id']) ? $info['vision_model_id'] : '')), 0, 64);
        // 留空=默认模型时校验非空串合法（仅字母数字点横线）
        if ($settings['vision_model_id'] !== '' && !preg_match('/^[\w\.\-:]+$/', $settings['vision_model_id'])) {
            return json(['status' => 0, 'msg' => '视觉模型标识格式不正确']);
        }

        // 风格行：按 template_id 白名单更新（名称/描述/prompt/排序），prompt 同步回写模板
        $stylesIn = input('post.styles/a', []);
        if (is_string($stylesIn)) $stylesIn = json_decode($stylesIn, true);
        $newStyles = [];
        if (is_array($stylesIn) && count($stylesIn)) {
            foreach ($stylesIn as $s) {
                $tid = intval(isset($s['template_id']) ? $s['template_id'] : 0);
                if ($tid <= 0) continue;
                $tpl = Db::name('photo_template')->where('aid', aid)->where('id', $tid)->find();
                if (!$tpl) return json(['status' => 0, 'msg' => '风格模板不存在(id=' . $tid . ')']);
                $sname = mb_substr(trim((string)(isset($s['name']) ? $s['name'] : $tpl['name'])), 0, 60);
                $sdesc = mb_substr(trim((string)(isset($s['desc']) ? $s['desc'] : '')), 0, 100);
                $ssort = intval(isset($s['sort']) ? $s['sort'] : $tpl['sort']);
                $prompt = trim((string)(isset($s['prompt_tpl']) ? $s['prompt_tpl'] : ''));
                if ($prompt !== '' && mb_strlen($prompt) > 1000) return json(['status' => 0, 'msg' => '风格提示词过长（限1000字）:' . $sname]);
                // 占位变量消毒：仅允许既定变量，其余 {xxx} 原样保留会送进引擎，剥除防注入
                $prompt = preg_replace('/\{(?!gender\}|face\}|hair\}|makeup\}|outfit\}|colors\})[^{}]{0,40}\}/u', '', $prompt);
                $params = json_decode((string)$tpl['params_map'], true);
                if (!is_array($params)) $params = [];
                if ($prompt !== '') $params['prompt'] = $prompt;
                Db::name('photo_template')->where('aid', aid)->where('id', $tid)->update([
                    'name' => $sname !== '' ? $sname : $tpl['name'],
                    'sort' => $ssort,
                    'params_map' => json_encode($params, JSON_UNESCAPED_UNICODE),
                    'updatetime' => time(),
                ]);
                $newStyles[] = ['template_id' => $tid, 'name' => $sname, 'desc' => $sdesc, 'sort' => $ssort];
            }
            if (count($newStyles)) $settings['styles'] = $newStyles;
        }

        $cover = trim((string)(isset($info['cover']) ? $info['cover'] : ''));
        $cover = preg_replace('#^https?://[^/]+/#i', '', $cover);
        $data = [
            'name' => $name,
            'subtitle' => mb_substr(trim((string)(isset($info['subtitle']) ? $info['subtitle'] : '')), 0, 100),
            'description' => mb_substr(trim((string)(isset($info['description']) ? $info['description'] : '')), 0, 1000),
            'settings' => json_encode($settings, JSON_UNESCAPED_UNICODE),
            'status' => empty($info['status']) ? 0 : 1,
            'sort' => intval(isset($info['sort']) ? $info['sort'] : $app['sort']),
            'updatetime' => time(),
        ];
        if ($cover !== '') $data['cover'] = $cover;
        Db::name('photo_app')->where('aid', aid)->where('code', PhotoAppAnalysis::CODE)->update($data);
        // 启用前置校验：风格必须齐备
        if ($data['status'] == 1 && count(PhotoAppAnalysis::getStyles(aid)) < 2) {
            return json(['status' => 1, 'msg' => '保存成功，但风格模板不足，启用前请先执行预置 SQL']);
        }
        \app\common\System::plog('保存创作应用设置-' . PhotoAppAnalysis::CODE);
        return json(['status' => 1, 'msg' => '保存成功', 'url' => (string)url('settings')]);
    }

    /** 分析记录列表 */
    public function analysisList()
    {
        if (request()->isAjax()) {
            $where = [['a.aid', '=', aid], ['a.isdel', '=', 0], ['a.app_code', '=', PhotoAppAnalysis::CODE]];
            if (input('?param.status') && input('param.status') !== '') $where[] = ['a.status', '=', input('param.status/d')];
            if (input('param.keyword')) $where[] = ['m.nickname', 'like', '%' . input('param.keyword') . '%'];
            $count = Db::name('photo_analysis')->alias('a')
                ->join('member m', 'm.id=a.mid', 'LEFT')->where($where)->count();
            $page = max(1, intval(input('param.page', 1)));
            $limit = max(1, intval(input('param.limit', 20)));
            $list = Db::name('photo_analysis')->alias('a')
                ->join('member m', 'm.id=a.mid', 'LEFT')
                ->where($where)->page($page, $limit)
                ->field('a.*,m.nickname')
                ->order('a.id desc')->select()->toArray();
            $statusText = [0 => '待分析', 1 => '分析中', 2 => '分析成功', 3 => '分析失败', 4 => '照片不合格'];
            foreach ($list as &$row) {
                $row['status_text'] = isset($statusText[intval($row['status'])]) ? $statusText[intval($row['status'])] : '未知';
                $row['image_url'] = $row['source_image'] ? (preg_match('#^https?://#', $row['source_image']) ? $row['source_image'] : PRE_URL . '/' . ltrim($row['source_image'], '/')) : '';
                $row['date_text'] = $row['createtime'] ? date('Y-m-d H:i', $row['createtime']) : '';
            }
            unset($row);
            return json(['code' => 0, 'msg' => '查询成功', 'count' => $count, 'data' => $list]);
        }
        return View::fetch();
    }

    /** 分析记录详情（弹窗看完整 result_json） */
    public function analysisDetail()
    {
        $id = input('param.id/d', 0);
        $info = Db::name('photo_analysis')->where('aid', aid)->where('id', $id)->find();
        if (!$info) return json(['status' => 0, 'msg' => '记录不存在']);
        $info['result_pretty'] = $info['result_json'] ? json_encode(json_decode((string)$info['result_json'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '';
        $info['image_url'] = $info['source_image'] ? (preg_match('#^https?://#', $info['source_image']) ? $info['source_image'] : PRE_URL . '/' . ltrim($info['source_image'], '/')) : '';
        $info['date_text'] = $info['createtime'] ? date('Y-m-d H:i:s', $info['createtime']) : '';
        $info['orders'] = $info['batch_id'] ? Db::name('photo_order')->where('aid', aid)->where('theme_batch_id', $info['batch_id'])
            ->field('id,template_name,status,output_image,error_msg,createtime')->order('id asc')->select()->toArray() : [];
        $orderStatusText = [0 => '待支付', 1 => '待生成', 2 => '生成中', 3 => '已完成', 4 => '失败', 5 => '已退款'];
        foreach ($info['orders'] as &$o) {
            $o['status_text'] = isset($orderStatusText[intval($o['status'])]) ? $orderStatusText[intval($o['status'])] : '未知';
            $o['output_url'] = $o['output_image'] ? (preg_match('#^https?://#', $o['output_image']) ? $o['output_image'] : PRE_URL . '/' . ltrim($o['output_image'], '/')) : '';
            $o['date_text'] = $o['createtime'] ? date('Y-m-d H:i', $o['createtime']) : '';
        }
        unset($o);
        View::assign('info', $info);
        return View::fetch();
    }

    /** 分析记录删除（软删，图片文件保留——出图订单仍可能引用） */
    public function analysisDel()
    {
        $ids = input('post.ids/a', []);
        $ids = array_filter(array_map('intval', (is_array($ids) ? $ids : [])));
        if (!$ids) return json(['status' => 0, 'msg' => '请选择数据']);
        Db::name('photo_analysis')->where('aid', aid)->where('id', 'in', $ids)->update(['isdel' => 1, 'updatetime' => time()]);
        \app\common\System::plog('删除创作分析记录' . implode(',', $ids));
        return json(['status' => 1, 'msg' => '删除成功']);
    }
}
