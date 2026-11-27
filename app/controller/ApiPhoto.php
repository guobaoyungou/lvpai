<?php
// +----------------------------------------------------------------------
// | 艺为AI照相馆 — C 端接口（P1 中台 photo 模块）
// +----------------------------------------------------------------------
// | 状态机：0待支付 → 1已支付待生成 → 2生成中 → 3完成 / 4失败 → 5已退款
// | 链路：上传(ApiImageupload) → createOrder → 支付(复用payorder) →
// |       paynotify(支付确认,零侵入旁路) → 异步生成(ApiPhotoWebhook/execute) →
// |       status轮询 → result取成品
// | 宪法约束：全部新增零侵入；查询全部带 aid；支付回调不改 Notify 主体
// +----------------------------------------------------------------------
namespace app\controller;

use app\controller\ApiCommon;
use think\facade\Db;
use photo\NodeToolClient;

class ApiPhoto extends ApiCommon
{
    public function initialize()
    {
        parent::initialize();
        if (!getcustom('photo_module')) {
            echojson(['status' => 0, 'msg' => 'AI照相馆功能未开启']);
        }
        $check = NodeToolClient::checkEnabled($this->aid);
        if (!$check['status']) {
            echojson(['status' => 0, 'msg' => $check['msg']]);
        }
        // P1：模板橱窗免登录可浏览；其余方法各自校验登录
    }

    /** 需登录方法统一入口校验 */
    private function requireLogin()
    {
        $this->checklogin();
    }

    /**
     * 创作分类树 / 地域标签树（免登录；创作页分类 chips 与模板中心分类胶囊数据源）
     * 只输出启用节点：一级平铺 + child_ids（含全部后代，前端按子树过滤模板 cate_id）
     * 过滤引擎不可达影响：纯本站表查询，无引擎依赖
     */
    public function categories()
    {
        $cates = Db::name('photo_category')->where('aid', $this->aid)->where('status', 1)
            ->field('id,pid,name')->order('sort desc,id asc')->select()->toArray();
        $locs = Db::name('photo_location')->where('aid', $this->aid)->where('status', 1)
            ->field('id,pid,name')->order('sort desc,id asc')->select()->toArray();
        return $this->json(['status' => 1, 'data' => [
            'categories' => $this->buildCateTree($cates),
            'locations'  => $this->buildCateTree($locs),
        ]]);
    }

    /** 树行集合 → 一级平铺 + child_ids（后代 id 去重；子级未启用不入选） */
    private function buildCateTree($rows)
    {
        $childMap = [];
        $l1 = [];
        foreach ($rows as $r) {
            $pid = intval($r['pid']);
            if ($pid === 0) {
                $l1[] = ['id' => intval($r['id']), 'name' => (string)$r['name'], 'child_ids' => []];
            } else {
                $childMap[$pid][] = intval($r['id']);
            }
        }
        foreach ($l1 as &$c) {
            $ids = [];
            $stack = isset($childMap[$c['id']]) ? $childMap[$c['id']] : [];
            while ($stack) {
                $cid = array_pop($stack);
                if (in_array($cid, $ids)) continue;
                $ids[] = $cid;
                if (isset($childMap[$cid])) foreach ($childMap[$cid] as $g) $stack[] = $g;
            }
            $c['child_ids'] = array_values($ids);
        }
        unset($c);
        return $l1;
    }

    /**
     * 模板列表（分页）
     * POST page, category（老字符串分类，保留兼容）, media_type（photo照片/video视频，空=全部）,
     *      cate_id（新分类树 id，含其启用子级）, location_id（地域标签 id，逗号串多选匹配）
     */
    public function templates()
    {
        $page  = max(1, intval(input('post.page', 1)));
        $category = trim(input('post.category', ''));
        $mediaType = trim(input('post.media_type', ''));
        $cateId = intval(input('post.cate_id', 0));
        $locationId = intval(input('post.location_id', 0));
        $where = [
            ['aid', '=', $this->aid],
            ['status', '=', 1],
        ];
        if ($category !== '') $where[] = ['category', '=', $category];
        if ($mediaType !== '') $where[] = ['media_type', '=', $mediaType];
        // 新分类树筛选：cate_id 及其启用子级（与创作分类树最深 3 级一致）
        if ($cateId > 0) {
            $ids = [$cateId];
            $pidMap = Db::name('photo_category')->where('aid', $this->aid)->where('status', 1)->column('pid', 'id');
            $stack = [$cateId];
            while ($stack) {
                $pid = array_pop($stack);
                foreach ($pidMap as $cid => $cpid) {
                    if ($cpid == $pid && !in_array($cid, $ids)) { $ids[] = $cid; $stack[] = $cid; }
                }
            }
            $where[] = ['cate_id', 'in', $ids];
        }
        $query = Db::name('photo_template')->where($where);
        // 地域标签筛选：location_ids 为逗号分隔多选串，FIND_IN_SET 匹配（id 已 intval 无注入面）
        if ($locationId > 0) $query->whereRaw("FIND_IN_SET({$locationId},location_ids)");
        $list = $query
            ->field('id,name,category,cate_id,location_ids,media_type,cover,price,sort,point_price,photo_count,charge_mode,createtime')
            ->order('sort desc,id asc')
            ->page($page, 20)
            ->select()
            ->toArray();
        // 真实使用量：该模板已完成订单数（官网展示用，非编造数据）
        $tids = array_column($list, 'id');
        $useCounts = $tids ? Db::name('photo_order')
            ->where('aid', $this->aid)
            ->where('template_id', 'in', $tids)
            ->where('status', 3)
            ->where('isdel', 0)
            ->group('template_id')
            ->column('COUNT(*)', 'template_id') : [];
        foreach ($list as &$v) {
            $v['price'] = floatval($v['price']);
            $v['point_price'] = intval($v['point_price']);
            $v['photo_count'] = max(1, intval($v['photo_count']));
            $v['charge_mode'] = $v['charge_mode'] === 'point' ? 'point' : 'money';
            $v['createtime'] = intval($v['createtime']);
            $v['use_count'] = isset($useCounts[$v['id']]) ? intval($useCounts[$v['id']]) : 0;
            if ($v['cover']) $v['cover'] = PRE_URL . '/' . ltrim($v['cover'], '/');
        }
        unset($v);
        // 未设封面的模板：用该模板最新已完成订单成品作封面（与模型封面回退同一规则）
        $needTpl = [];
        foreach ($list as $v) if (empty($v['cover'])) $needTpl[] = intval($v['id']);
        if ($needTpl) {
            $rows = Db::name('photo_order')->where('aid', $this->aid)->where('status', 3)->where('isdel', 0)
                ->where('template_id', 'in', $needTpl)->order('id desc')->limit(1000)
                ->field('template_id,output_image,output_video,media_type')->select()->toArray();
            $latest = [];
            foreach ($rows as $r) {
                $tid = intval($r['template_id']);
                if (isset($latest[$tid])) continue;
                $main = ($r['media_type'] === 'video') ? ($r['output_video'] ?: $r['output_image']) : ($r['output_image'] ?: $r['output_video']);
                if ($main) $latest[$tid] = $main;
            }
            foreach ($list as &$v) {
                if (empty($v['cover']) && isset($latest[intval($v['id'])])) {
                    $v['cover'] = PRE_URL . '/' . ltrim($latest[intval($v['id'])], '/');
                }
            }
            unset($v);
        }
        return $this->json(['status' => 1, 'data' => ['list' => $list]]);
    }

    /**
     * 模板详情·样片墙（免登录；该模板最新已完成成品，仅图片/视频URL，无会员信息脱敏展示）
     * 与 templates 封面回退同一数据规则；POST template_id
     */
    public function tplSamples()
    {
        $tid = intval(input('post.template_id', 0));
        if ($tid <= 0) return $this->json(['status' => 0, 'msg' => '参数错误']);
        $rows = Db::name('photo_order')->where('aid', $this->aid)->where('template_id', $tid)
            ->where('status', 3)->where('isdel', 0)
            ->field('output_image,output_video,media_type')
            ->order('id desc')->limit(6)->select()->toArray();
        $list = [];
        foreach ($rows as $r) {
            $isVideo = ($r['media_type'] === 'video');
            $main = $isVideo ? ($r['output_video'] ?: $r['output_image']) : ($r['output_image'] ?: $r['output_video']);
            if (!$main) continue;
            $list[] = [
                'url'        => PRE_URL . '/' . ltrim($main, '/'),
                'poster'     => ($isVideo && $r['output_image']) ? PRE_URL . '/' . ltrim($r['output_image'], '/') : '',
                'media_type' => $isVideo ? 'video' : 'photo',
            ];
        }
        return $this->json(['status' => 1, 'data' => ['list' => $list]]);
    }

    /**
     * 官网样片墙（模板三）：免登录，仅返回后台标记「精选」的已完成订单成品
     * 脱敏：不含会员信息/订单号/源照片；POST page
     */
    public function showcase()
    {
        $page = max(1, intval(input('post.page', 1)));
        $list = Db::name('photo_order')
            ->where('aid', $this->aid)
            ->where('status', 3)
            ->where('isdel', 0)
            ->where('is_showcase', 1)
            ->field('id,template_id,template_name,media_type,output_image,output_video,createtime')
            ->order('id desc')
            ->page($page, 20)
            ->select()
            ->toArray();
        // 模板信息（封面/点价/照片数）用于卡片展示与深链
        $tids = array_values(array_unique(array_filter(array_column($list, 'template_id'))));
        $tpls = $tids ? Db::name('photo_template')->where('id', 'in', $tids)
            ->column('name,cover,point_price,photo_count,charge_mode,price,media_type,category,createtime', 'id') : [];
        $useCounts = $tids ? Db::name('photo_order')
            ->where('aid', $this->aid)
            ->where('template_id', 'in', $tids)
            ->where('status', 3)
            ->where('isdel', 0)
            ->group('template_id')
            ->column('COUNT(*)', 'template_id') : [];
        foreach ($list as &$v) {
            $isVideo = ($v['media_type'] === 'video');
            $main = $isVideo ? $v['output_video'] : $v['output_image'];
            if (!$main) { $v = null; continue; }
            $tpl = isset($tpls[$v['template_id']]) ? $tpls[$v['template_id']] : [];
            $poster = $v['output_image'] ? PRE_URL . '/' . ltrim($v['output_image'], '/') : '';
            // 图片单直接用成品作封面；视频单无封面帧时回退模板封面
            $cover = (!$isVideo && $main) ? PRE_URL . '/' . ltrim($main, '/') : ($poster ?: (!empty($tpl['cover']) ? PRE_URL . '/' . ltrim($tpl['cover'], '/') : ''));
            $v = [
                'template_id'   => intval($v['template_id']),
                'template_name' => $v['template_name'],
                'media_type'    => $isVideo ? 'video' : 'photo',
                'url'           => PRE_URL . '/' . ltrim($main, '/'),
                'cover'         => $cover,
                'point_price'   => isset($tpl['point_price']) ? intval($tpl['point_price']) : 0,
                'photo_count'   => isset($tpl['photo_count']) ? max(1, intval($tpl['photo_count'])) : 1,
                'charge_mode'   => (isset($tpl['charge_mode']) && $tpl['charge_mode'] === 'point') ? 'point' : 'money',
                'price'         => isset($tpl['price']) ? floatval($tpl['price']) : 0,
                'category'      => isset($tpl['category']) ? (string)$tpl['category'] : '',
                'createtime'    => isset($tpl['createtime']) ? intval($tpl['createtime']) : 0,
                'use_count'     => isset($useCounts[$v['template_id']]) ? intval($useCounts[$v['template_id']]) : 0,
            ];
        }
        unset($v);
        $list = array_values(array_filter($list));
        return $this->json(['status' => 1, 'data' => ['list' => $list]]);
    }

    /**
     * 官网模型卡片（模板三·图片/音频模型Tab）：免登录，读取 AI 模型管理真实模型
     * POST type=text|image|video|audio（空=全部）
     */
    public function models()
    {
        $type = trim((string)input('post.type', ''));
        $where = [['aid', '=', $this->aid], ['status', '=', 1]];
        if ($type !== '' && in_array($type, ['text', 'image', 'video', 'audio'], true)) $where[] = ['type', '=', $type];
        $list = Db::name('ai_model')->where($where)->order('sort desc,id asc')->limit(200)
            ->field('id,provider,type,model_id,name,desc,charge_type,charge_value,input_price,output_price,createtime,cover')
            ->select()->toArray();
        $names = \ai\AiHelper::providerNames($this->aid);
        foreach ($list as &$v) {
            $v['provider_name'] = isset($names[$v['provider']]) ? $names[$v['provider']] : $v['provider'];
            $v['charge_value'] = floatval($v['charge_value']);
            $v['input_price'] = floatval($v['input_price']);
            $v['output_price'] = floatval($v['output_price']);
            $v['createtime'] = intval($v['createtime']);
            $v['cover'] = !empty($v['cover']) ? PRE_URL . '/' . ltrim($v['cover'], '/') : '';
        }
        unset($v);
        // 未设推荐封面的模型：用该模型最新生成的图片/视频作封面（5分钟缓存）
        $needModels = [];
        foreach ($list as $v) if ($v['cover'] === '') $needModels[] = (string)$v['model_id'];
        if ($needModels) {
            $map = cache('ot_model_latest_works_' . $this->aid);
            if (!is_array($map)) {
                $map = [];
                $tok = NodeToolClient::engineToken($this->aid);
                $base = NodeToolClient::getStudioApiBase($this->aid);
                if ($tok !== '' && $base !== '') {
                    foreach ($this->otCompletedGenerations($tok, $base, 8, $needModels) as $g) {
                        $mid2 = (string)($g['model'] ?? '');
                        if ($mid2 === '' || isset($map[$mid2])) continue;
                        $ids = is_array($g['asset_ids'] ?? null) ? $g['asset_ids'] : [];
                        foreach ($ids as $aid2) {
                            if (preg_match('/^[a-f0-9]{32}$/', (string)$aid2)) {
                                $map[$mid2] = ['id' => (string)$aid2, 'kind' => strpos((string)($g['capability'] ?? ''), 'video') !== false ? 'video' : 'image'];
                                break;
                            }
                        }
                    }
                }
                cache('ot_model_latest_works_' . $this->aid, $map, 300);
            }
            foreach ($list as &$v) {
                if ($v['cover'] === '' && isset($map[$v['model_id']])) {
                    $v['cover'] = '/index.php?s=/ApiPhoto/assetProxy&aid=' . $this->aid . '&id=' . $map[$v['model_id']]['id'];
                    $v['cover_kind'] = $map[$v['model_id']]['kind'];
                }
            }
            unset($v);
        }
        return $this->json(['status' => 1, 'data' => ['list' => $list, 'count' => count($list)]]);
    }

    /**
     * 为无封面的模型用「该模型＋已配置密钥」真实生成默认封面（管理员触发，落 ai_model.cover）
     * POST id
     */
    public function genModelCover()
    {
        // 管理员（后台）或已登录会员均可触发；此处为运营生成默认封面，优先管理员会话
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        if ($mid <= 0 && !session('?ADMIN_LOGIN')) return $this->json(['status' => 0, 'msg' => '请先登录']);
        $id = intval(input('post.id', 0));
        $m = Db::name('ai_model')->where('aid', $this->aid)->where('id', $id)->find();
        if (!$m) return $this->json(['status' => 0, 'msg' => '模型不存在']);
        if (!empty($m['cover'])) return $this->json(['status' => 1, 'msg' => '已有封面', 'data' => ['cover' => PRE_URL . '/' . ltrim($m['cover'], '/')]]);
        // 用该模型自身＋其服务商密钥生成封面
        $cfg = \ai\AiHelper::getConfig($this->aid, 0);
        if (!$cfg) return $this->json(['status' => 0, 'msg' => 'AI 未配置']);
        $cfg = \ai\AiHelper::applyProviderKey($this->aid, (string)$m['provider'], $cfg);
        $provider = \ai\AiFactory::create($this->aid, (string)$m['provider'], $cfg);
        if (!$provider) $provider = \ai\AiFactory::create($this->aid, 'bailian', $cfg);
        if (!$provider) return $this->json(['status' => 0, 'msg' => '服务商驱动不可用']);
        $prompt = '高质量宣传封面图，主题：' . $m['name'] . '（' . $m['model_id'] . '），' . ($m['type'] === 'video' ? '电影感画面' : '精美视觉') . '，无文字';
        $rs = $provider->generateImage($prompt, ['model' => $m['model_id'], 'count' => 1, 'size' => '768*768']);
        if (empty($rs['status'])) return $this->json(['status' => 0, 'msg' => '生成失败：' . ($rs['msg'] ?? '')]);
        $urls = $rs['urls'] ?? [];
        // 异步任务轮询
        if (empty($urls) && !empty($rs['task_id']) && ($rs['task_status'] ?? '') === 'PENDING') {
            for ($i = 0; $i < 20; $i++) {
                sleep(3);
                $q = $provider->queryTask($rs['task_id']);
                if (($q['task_status'] ?? '') === 'SUCCEEDED') { $urls = $q['urls'] ?? []; break; }
                if (in_array(($q['task_status'] ?? ''), ['FAILED', 'UNKNOWN'], true)) break;
            }
        }
        if (empty($urls)) return $this->json(['status' => 0, 'msg' => '生成超时或无结果']);
        $b64 = \photo\NodeToolClient::imageToBase64($this->aid, $urls[0]);
        if ($b64 === false) return $this->json(['status' => 0, 'msg' => '封面拉取失败']);
        $path = \photo\NodeToolClient::saveOutputImage($this->aid, $b64, 'image/png');
        if ($path === false) return $this->json(['status' => 0, 'msg' => '封面落盘失败']);
        Db::name('ai_model')->where('id', $id)->update(['cover' => $path, 'updatetime' => time()]);
        return $this->json(['status' => 1, 'msg' => '封面已生成', 'data' => ['cover' => PRE_URL . '/' . ltrim($path, '/')]]);
    }

    /**
     * 官网工作流卡片（模板三·工作流Tab）：免登录，读取创作平台（NodeTool 引擎）真实工作流
     * 返回轻量卡片字段（不含 graph）；画布地址经桥接同源跳转
     */
    public function workflows()
    {
        // 读取工作台「示例」工作流（Templates Gallery），与工作台示例面板同源
        $r = NodeToolClient::listExamples($this->aid);
        if (empty($r['status'])) {
            return $this->json(['status' => 0, 'msg' => isset($r['msg']) ? $r['msg'] : '引擎不可用']);
        }
        $rows = isset($r['data']) && is_array($r['data']) ? $r['data'] : [];
        $list = [];
        foreach ($rows as $w) {
            if (!is_array($w) || empty($w['id'])) continue;
            $thumb = (string)($w['thumbnail_url'] ?? '');
            $list[] = [
                'id' => (string)$w['id'],
                'name' => trim((string)($w['name'] ?? '')) ?: '未命名工作流',
                'description' => mb_substr(trim((string)($w['description'] ?? '')), 0, 120),
                'tags' => array_values(array_filter(array_map('strval', is_array($w['tags'] ?? null) ? $w['tags'] : []))),
                'thumbnail' => $thumb !== '' ? '/index.php?s=/ApiPhoto/wfThumb&aid=' . $this->aid . '&u=' . rawurlencode($thumb) : '',
                'node_count' => isset($w['graph']['nodes']) && is_array($w['graph']['nodes']) ? count($w['graph']['nodes']) : 0,
                'updated_at' => (string)($w['updated_at'] ?? ''),
                'created_at' => (string)($w['created_at'] ?? ''),
                'run_mode' => (string)($w['run_mode'] ?? ''),
                'package_name' => (string)($w['package_name'] ?? ''),
                'is_example' => 1,
                'canvas_url' => '/index.php?s=/photo_auth/otCanvas&aid=' . $this->aid . '&id=' . rawurlencode((string)$w['id']),
            ];
        }
        return $this->json(['status' => 1, 'data' => ['list' => $list, 'count' => count($list)]]);
    }

    /** 示例缩略图同源代理（免登录，仅放行 examples/thumbnails 路径） */
    public function wfThumb()
    {
        $u = (string)input('param.u', '');
        $u = html_entity_decode($u, ENT_QUOTES, 'UTF-8');
        $path = (string)parse_url($u, PHP_URL_PATH);
        $query = (string)parse_url($u, PHP_URL_QUERY);
        if (strpos($path, '/api/workflows/examples/thumbnails/') !== 0) {
            return response('', 404);
        }
        $full = $path . ($query !== '' ? '?' . $query : '');
        $rs = NodeToolClient::fetchExampleThumb($this->aid, $full);
        if ($rs === false) return response('', 404);
        return response($rs['bin'], 200, ['Content-Type' => $rs['mime'], 'Cache-Control' => 'public, max-age=86400']);
    }

    /**
     * 官网六类创作素材卡片（模板三·应用/分镜/时间线/草图/3D模型/游戏Tab）
     * 免登录，读取创作平台（NodeTool 引擎）真实示例
     * POST type=apps|storyboards|timelines|games|sketches|models3d
     */
    public function gallery()
    {
        $type = trim((string)input('post.type', ''));
        $allow = ['apps', 'storyboards', 'timelines', 'games', 'sketches', 'models3d'];
        if (!in_array($type, $allow, true)) return $this->json(['status' => 0, 'msg' => '未知类型']);
        $r = NodeToolClient::listGalleryExamples($this->aid, $type);
        if (empty($r['status'])) return $this->json(['status' => 0, 'msg' => isset($r['msg']) ? $r['msg'] : '引擎不可用']);
        $list = isset($r['data']) && is_array($r['data']) ? $r['data'] : [];
        return $this->json(['status' => 1, 'data' => ['list' => $list, 'count' => count($list)]]);
    }

    /** 六类示例缩略图/资产同源代理（免登录，仅放行白名单路径） */
    public function galleryThumb()
    {
        $u = (string)input('param.u', '');
        $u = html_entity_decode($u, ENT_QUOTES, 'UTF-8');
        $rs = NodeToolClient::fetchGalleryThumb($this->aid, $u);
        if ($rs === false) return response('', 404);
        return response($rs['bin'], 200, ['Content-Type' => $rs['mime'], 'Cache-Control' => 'public, max-age=86400']);
    }

    /** 安装六类示例到用户项目并返回查看地址（登录会员/管理员） */
    public function installGallery()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        if ($mid <= 0 && !session('?ADMIN_LOGIN')) return $this->json(['status' => 0, 'msg' => '请先登录']);
        $type = trim((string)input('post.type', ''));
        $slug = trim((string)input('post.slug', ''));
        $name = trim((string)input('post.name', ''));
        $allow = ['apps', 'storyboards', 'timelines', 'games', 'sketches', 'models3d'];
        if (!in_array($type, $allow, true) || $slug === '') return $this->json(['status' => 0, 'msg' => '参数错误']);
        $r = NodeToolClient::installGalleryExample($this->aid, $type, $slug, $name);
        if (empty($r['status'])) return $this->json(['status' => 0, 'msg' => isset($r['msg']) ? $r['msg'] : '安装失败']);
        return $this->json(['status' => 1, 'msg' => '已添加到我的项目', 'data' => $r['data']]);
    }

    /**
     * 引擎资产同源代理（免登录公开展示面：模型作品展示等）
     * GET id → 服务端带 token 拉 /api/storage/{engine_user}/{id}.{ext} 回流浏览器
     * 安全边界：id 为 32 位随机 hex 不可枚举（capability-URL）；file 模式仅限本租户引擎用户
     */
    public function assetProxy()
    {
        $eu = Db::name('photo_engine_user')->where('aid', $this->aid)->find();
        if (!$eu) return response('', 404);
        // file 模式：{engine_user}/{name.ext}（bridge 重写 storage 直链用，仅限本租户引擎用户）
        $file = trim((string)input('param.file', ''));
        $candidates = [];
        if ($file !== '') {
            if (!preg_match('#^[A-Za-z0-9._-]{3,64}/[A-Za-z0-9._-]{3,128}$#', $file) || strpos($file, '..') !== false) return response('', 404);
            $owner = explode('/', $file)[0];
            if ($owner !== (string)$eu['engine_user_id']) return response('', 403);
            $candidates[] = $file;
        } else {
            $id = trim((string)input('param.id', ''));
            if (!preg_match('/^[a-f0-9]{32}$/', $id)) return response('', 404);
            foreach (['png', 'jpg', 'jpeg', 'webp', 'mp4', 'mp3', 'wav'] as $ext) $candidates[] = $eu['engine_user_id'] . '/' . $id . '.' . $ext;
        }
        $tok = NodeToolClient::engineToken($this->aid);
        $base = NodeToolClient::getStudioApiBase($this->aid);
        foreach ($candidates as $key) {
            $ch = curl_init($base . '/api/storage/' . $key);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
                CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
            $bin = curl_exec($ch);
            $hc = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $ct = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);
            if ($hc == 200 && $bin !== false && strlen($bin) > 64) {
                return response($bin, 200, ['Content-Type' => $ct ?: 'application/octet-stream', 'Cache-Control' => 'private, max-age=86400']);
            }
        }
        return response('', 404);
    }

    /**
     * 资产页·聚合用户在工作台的全部资产（登录会员/管理员）
     * 类型：项目/工作流/应用/聊天记录/上传与生成文件/分镜/时间线/草图/脚本/JS脚本/收藏/游戏
     */
    public function assets()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        if ($mid <= 0 && !session('?ADMIN_LOGIN')) return $this->json(['status' => 0, 'msg' => '请先登录']);
        $tok = NodeToolClient::engineToken($this->aid);
        $base = NodeToolClient::getStudioApiBase($this->aid);
        if ($tok === '' || $base === '') return $this->json(['status' => 0, 'msg' => '引擎不可用']);
        $get = function ($proc, $input = []) use ($base, $tok) {
            $ch = curl_init($base . '/trpc/' . $proc . '?input=' . urlencode(json_encode(['json' => $input])));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25,
                CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
            $raw = curl_exec($ch);
            curl_close($ch);
            $d = json_decode($raw, true);
            return isset($d['result']['data']) ? $d['result']['data'] : [];
        };
        $rows = function ($data, $keys) {
            if (!is_array($data)) return [];
            if (isset($data[0])) return $data;
            foreach ($keys as $k) if (isset($data[$k]) && is_array($data[$k])) return $data[$k];
            return [];
        };
        $out = [];
        $proj = $rows($get('projects.list'), ['projects']);
        foreach ($proj as $p) $out[] = ['type' => 'project', 'id' => $p['id'], 'name' => $p['name'] ?? '项目', 'meta' => !empty($p['isPersonal']) ? '个人空间' : '项目', 'time' => $p['updatedAt'] ?? ''];
        $wf = $rows($get('workflows.list'), ['workflows']);
        foreach ($wf as $w) $out[] = ['type' => 'workflow', 'id' => $w['id'], 'name' => $w['name'] ?? '工作流', 'meta' => '工作流', 'time' => $w['updated_at'] ?? ''];
        $app = $rows($get('applications.list'), ['applications']);
        foreach ($app as $a) $out[] = ['type' => 'app', 'id' => $a['id'], 'name' => $a['name'] ?? '应用', 'meta' => '应用', 'time' => $a['updatedAt'] ?? ''];
        $th = $rows($get('threads.list'), ['threads']);
        foreach ($th as $t) $out[] = ['type' => 'chat', 'id' => $t['id'], 'name' => $t['title'] ?? ($t['name'] ?? '聊天'), 'meta' => '聊天记录', 'time' => $t['updatedAt'] ?? ''];
        $as = $rows($get('assets.list', ['page_size' => 200]), ['assets']);
        foreach ($as as $a) {
            $ct = $a['content_type'] ?? '';
            $kind = strpos($ct, 'image') === 0 ? '图片' : (strpos($ct, 'video') === 0 ? '视频' : (strpos($ct, 'audio') === 0 ? '音频' : '文件'));
            $gen = !empty($a['metadata']['generation']);
            $out[] = ['type' => 'file', 'id' => $a['id'], 'name' => $a['name'] ?? '文件', 'meta' => ($gen ? '生成' : '上传') . $kind, 'time' => $a['updated_at'] ?? '', 'ct' => $ct];
        }
        $sb = $rows($get('storyboards.list'), ['storyboards']);
        foreach ($sb as $s) $out[] = ['type' => 'storyboard', 'id' => $s['id'], 'name' => $s['name'] ?? '分镜', 'meta' => '分镜·' . intval($s['shotCount'] ?? 0) . '镜', 'time' => $s['updatedAt'] ?? ''];
        $tl = $rows($get('timeline.list'), ['timelines', 'sequences']);
        foreach ($tl as $t) $out[] = ['type' => 'timeline', 'id' => $t['id'], 'name' => $t['name'] ?? '时间线', 'meta' => '时间线', 'time' => $t['updatedAt'] ?? ''];
        $sk = $rows($get('sketch.list'), ['sketches', 'documents']);
        foreach ($sk as $s) $out[] = ['type' => 'sketch', 'id' => $s['id'], 'name' => $s['name'] ?? '草图', 'meta' => '草图', 'time' => $s['updatedAt'] ?? ''];
        $sc = $rows($get('scripts.list'), ['scripts']);
        foreach ($sc as $s) $out[] = ['type' => 'script', 'id' => $s['id'], 'name' => $s['name'] ?? '脚本', 'meta' => '脚本', 'time' => $s['updatedAt'] ?? ''];
        $js = $rows($get('jsScripts.list'), ['jsScripts', 'scripts']);
        foreach ($js as $s) $out[] = ['type' => 'jsscript', 'id' => $s['id'], 'name' => $s['name'] ?? 'JS脚本', 'meta' => 'JS脚本', 'time' => $s['updatedAt'] ?? ''];
        $co = $rows($get('collections.list'), ['collections']);
        foreach ($co as $c2) $out[] = ['type' => 'collection', 'id' => $c2['id'], 'name' => $c2['name'] ?? '收藏', 'meta' => '收藏', 'time' => $c2['updatedAt'] ?? ''];
        $gm = $rows($get('games.listAll'), ['games']);
        foreach ($gm as $g) $out[] = ['type' => 'game', 'id' => $g['id'], 'name' => $g['name'] ?? '游戏', 'meta' => '游戏', 'time' => $g['draftUpdatedAt'] ?? ''];
        return $this->json(['status' => 1, 'data' => ['list' => $out, 'count' => count($out)]]);
    }

    /**
     * 模型详情页·作品展示（该模型真实生成作品，免登录浏览）
     * GET model_id → 引擎 generations.list 按 model 过滤 completed，返回资产 id/类型/提示词/时间
     */
    public function modelWorks()
    {
        $modelId = trim((string)input('param.model_id', ''));
        if ($modelId === '' || strlen($modelId) > 128) return $this->json(['status' => 0, 'msg' => '参数错误']);
        $tok = NodeToolClient::engineToken($this->aid);
        $base = NodeToolClient::getStudioApiBase($this->aid);
        if ($tok === '' || $base === '') return $this->json(['status' => 0, 'msg' => '引擎不可用']);
        $gens = $this->otCompletedGenerations($tok, $base, 4, [$modelId]);
        $works = [];
        $total = 0;
        foreach ($gens as $g) {
            if ((string)($g['model'] ?? '') !== $modelId) continue;
            $ids = is_array($g['asset_ids'] ?? null) ? $g['asset_ids'] : [];
            $total += count($ids);
            foreach ($ids as $aid) {
                if (!preg_match('/^[a-f0-9]{32}$/', (string)$aid)) continue;
                $works[] = [
                    'id' => $aid,
                    'prompt' => (string)($g['prompt'] ?? ''),
                    'time' => (string)($g['completed_at'] ?? ($g['started_at'] ?? '')),
                    'kind' => strpos((string)($g['capability'] ?? ''), 'video') !== false ? 'video' : 'image',
                ];
                if (count($works) >= 24) break 2;
            }
        }
        return $this->json(['status' => 1, 'data' => ['list' => $works, 'total' => $total]]);
    }

    /** 分页拉取引擎已完成生成（引擎list不支持status参数，PHP侧过滤；失败/重试记录不挤占窗口）
     *  $wantModels 非空时集齐各模型最新作品即早停；结果缓存5分钟 */
    private function otCompletedGenerations($tok, $base, $maxPages = 8, $wantModels = null)
    {
        $ck = 'ot_completed_gens_' . $this->aid . '_' . (is_array($wantModels) ? md5(json_encode($wantModels)) : 'all');
        $cached = cache($ck);
        if (is_array($cached)) return $cached;
        // 引擎已支持 model+status SQL 过滤：按模型精确取数（不受失败重试记录挤占）
        if (is_array($wantModels) && $wantModels) {
            $out = [];
            $ok = true;
            foreach (array_slice($wantModels, 0, 200) as $wm) {
                $inp = ['json' => ['limit' => 30, 'status' => 'completed', 'model' => $wm]];
                $ch = curl_init($base . '/trpc/generations.list?input=' . urlencode(json_encode($inp)));
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
                    CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
                $raw = curl_exec($ch);
                curl_close($ch);
                $d = json_decode((string)$raw, true);
                if (!is_array($d) || !isset($d['result']['data']['generations'])) { $ok = false; break; }
                foreach ($d['result']['data']['generations'] as $g) $out[] = $g;
            }
            if ($ok) { cache($ck, $out, 300); return $out; }
        }
        $out = [];
        $startKey = '';
        $have = [];
        $maxPages = max($maxPages, 20);
        for ($p = 0; $p < $maxPages; $p++) {
            $inp = ['json' => ['limit' => 500]];
            if ($startKey !== '') $inp['json']['start_key'] = $startKey;
            $ch = curl_init($base . '/trpc/generations.list?input=' . urlencode(json_encode($inp)));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
                CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
            $raw = curl_exec($ch);
            curl_close($ch);
            $d = json_decode((string)$raw, true);
            $gens = $d['result']['data']['generations'] ?? [];
            if (!is_array($gens) || !$gens) break;
            foreach ($gens as $g) {
                if ((string)($g['status'] ?? '') !== 'completed') continue;
                $out[] = $g;
                if (is_array($wantModels)) {
                    $mid2 = (string)($g['model'] ?? '');
                    if ($mid2 !== '' && !empty($g['asset_ids'])) $have[$mid2] = 1;
                }
            }
            if (is_array($wantModels) && $wantModels) {
                $done = true;
                foreach ($wantModels as $wm) if (!isset($have[$wm])) { $done = false; break; }
                if ($done) break;
            }
            $startKey = (string)($d['result']['data']['next'] ?? '');
            if ($startKey === '') break;
        }
        cache($ck, $out, 300);
        return $out;
    }

    /**
     * 交易闭环·模型报价（提交前显示所需点数）
     * POST model_id, kind(image/video/audio/music/text), count, duration
     * 按 AI模型管理 定价 × ai_set 汇率/倍率 计算；管理员豁免；未入库模型 need=0（结算按 provider 成本兜底）
     */
    public function modelQuote()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        $isAdmin = session('?ADMIN_LOGIN');
        if ($mid <= 0 && !$isAdmin) return $this->json(['status' => 0, 'need_login' => 1, 'msg' => '请先登录']);
        $modelId = trim((string)input('post.model_id', ''));
        $kind = trim((string)input('post.kind', 'image'));
        $count = max(1, intval(input('post.count', 1)));
        $duration = max(0, intval(input('post.duration', 0)));
        $set = Db::name('ai_set')->where('aid', $this->aid)->find();
        $rate = max(1, intval($set['token_rate'] ?? 1000));
        $mult = floatval($set['token_multiplier'] ?? 1.0) > 0 ? floatval($set['token_multiplier']) : 1.0;
        $need = 0; $name = $modelId;
        $model = $modelId !== '' ? Db::name('ai_model')->where('aid', $this->aid)->where('model_id', $modelId)->find() : null;
        if (!$model && $modelId !== '') {
            $model = Db::name('ai_model')->where('aid', $this->aid)->where('name', $modelId)->find();
        }
        if (!$model && $modelId !== '') {
            // 显示名带连字符/空格差异（如 Qwen-Image 2.0 vs Qwen Image 2.0）：规范化匹配
            $norm = strtolower(preg_replace('/[^a-z0-9.]/i', '', $modelId));
            $all = Db::name('ai_model')->where('aid', $this->aid)->where('status', 1)->field('id,name,model_id')->select()->toArray();
            foreach ($all as $m0) {
                if (strtolower(preg_replace('/[^a-z0-9.]/i', '', (string)$m0['name'])) === $norm) {
                    $model = Db::name('ai_model')->where('id', $m0['id'])->find();
                    break;
                }
            }
        }
        if ($model) {
            $name = $model['name'] ?: $modelId;
            if (($model['type'] ?? '') === 'text' || $kind === 'text' || $kind === 'chat') {
                $cost = \ai\AiHelper::calcTokenCost($model, ['_est_usage' => ['prompt_tokens' => 50, 'completion_tokens' => 1000]], 1, 0, $rate, $mult);
            } else {
                $dur = $duration;
                if (($model['type'] ?? '') === 'video' && $dur <= 0) $dur = 8; // 视频默认时长估算
                $cost = \ai\AiHelper::calcTokenCost($model, [], $count, $dur, $rate, $mult);
            }
            $need = max(0, intval($cost['tokens']));
        }
        $bal = $isAdmin ? 0 : intval(Db::name('member')->where('id', $mid)->value('ai_tokens'));
        return $this->json(['status' => 1, 'data' => [
            'need' => $need, 'balance' => $bal, 'enough' => $isAdmin || $bal >= $need,
            'exempt' => $isAdmin ? 1 : 0, 'name' => $name, 'known' => $model ? 1 : 0,
        ]]);
    }

    /**
     * 创作工具页·模型目录（免登录浏览，服务端带 token 代理引擎 models.all）
     */
    public function createModels()
    {
        $tok = NodeToolClient::engineToken($this->aid);
        $base = NodeToolClient::getStudioApiBase($this->aid);
        if ($tok === '' || $base === '') return $this->json(['status' => 0, 'msg' => '引擎不可用']);
        $ch = curl_init($base . '/trpc/models.all?input=' . urlencode(json_encode(['json' => []])));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn', 'Authorization: Bearer ' . $tok]]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $d = json_decode($raw, true);
        $rows = isset($d['result']['data']) && is_array($d['result']['data']) ? $d['result']['data'] : [];
        return $this->json(['status' => 1, 'data' => ['list' => $rows]]);
    }

    /**
     * 创作工具页·引擎会话 token（登录会员/管理员）
     * 返回 per-user engine token，前端经 /ws?api_key= 直连引擎复用工作台 generate_media 管线
     */
    public function engineToken()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        $anon = ($mid <= 0 && !session('?ADMIN_LOGIN'));
        $tok = NodeToolClient::engineToken($this->aid);
        if ($tok === '') return $this->json(['status' => 0, 'msg' => '引擎会话不可用']);
        // 未登录返回只读匿名 token（浏览用）；提交扣费仍由 bridge 拦截走会员登录
        return $this->json(['status' => 1, 'data' => ['token' => $tok, 'anon' => $anon ? 1 : 0]]);
    }

    /**
     * 创作工具页·图片/视频生成（1:1 复刻 liblib 创作二级菜单）
     * POST type=image|video, model_id, prompt, size/ratio, count/duration, resolution, ref_images[]
     * 真实调用模型＋服务商密钥生成，按 ai_model 定价扣 Token；异步返回 task_id 供 createTaskStatus 轮询
     */
    public function createGen()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        $isAdmin = session('?ADMIN_LOGIN');
        if ($mid <= 0 && !$isAdmin) return $this->json(['status' => 0, 'msg' => '请先登录']);
        $type = trim((string)input('post.type', ''));
        if (!in_array($type, ['image', 'video'], true)) return $this->json(['status' => 0, 'msg' => '参数错误']);
        $modelId = trim((string)input('post.model_id', ''));
        $prompt = trim((string)input('post.prompt', ''));
        if ($modelId === '' || $prompt === '') return $this->json(['status' => 0, 'msg' => '请选择模型并输入提示词']);
        $m = Db::name('ai_model')->where('aid', $this->aid)->where('model_id', $modelId)->where('status', 1)->find();
        if (!$m) return $this->json(['status' => 0, 'msg' => '模型不存在或已下架']);
        if (($m['type'] ?? '') !== $type) return $this->json(['status' => 0, 'msg' => '模型类型不匹配']);
        $count = max(1, min(4, intval(input('post.count', 1))));
        $duration = max(1, min(15, intval(input('post.duration', 5))));
        // 计费配置
        $set = Db::name('ai_set')->where('aid', $this->aid)->where('bid', 0)->find();
        $rate = max(1, intval($set['token_rate'] ?? 1000));
        $mult = floatval($set['token_multiplier'] ?? 1);
        $cost = \ai\AiHelper::calcTokenCost($m, [], $count, $duration, $rate, $mult);
        $need = intval($cost['tokens']);
        // 余额预检（管理员豁免扣费）
        if (!$isAdmin && $mid > 0) {
            $bal = intval(Db::name('member')->where('id', $mid)->value('ai_tokens'));
            if ($need > 0 && $bal < $need) {
                return $this->json(['status' => 0, 'need_recharge' => 1, 'msg' => 'Token余额不足', 'data' => ['balance' => $bal, 'need' => $need]]);
            }
        }
        // 参考图（私有路径→签名URL）
        $refs = input('post.ref_images/a', []);
        $refUrls = [];
        if (is_array($refs)) {
            foreach ($refs as $p) {
                $p = trim((string)$p);
                if ($p === '') continue;
                if (strpos($p, 'upload/ot_private/') === 0 && strpos($p, '..') === false) {
                    $cfgN = NodeToolClient::getConfig($this->aid);
                    $secret = $cfgN ? (string)$cfgN['webhook_secret'] : '';
                    if ($secret !== '' && $mid > 0) {
                        $exp = time() + 1800;
                        $sign = md5($p . '|' . $mid . '|' . $exp . '|' . $secret);
                        $refUrls[] = PRE_URL . '/index.php?s=/ApiPhotoWebhook/photoUrl&aid=' . $this->aid . '&p=' . urlencode($p) . '&mid=' . $mid . '&exp=' . $exp . '&sign=' . $sign;
                    }
                } elseif (strpos($p, 'http') === 0) {
                    $refUrls[] = $p;
                }
            }
        }
        $cfg = \ai\AiHelper::getConfig($this->aid, 0);
        if (!$cfg) return $this->json(['status' => 0, 'msg' => 'AI 未配置']);
        $cfg = \ai\AiHelper::applyProviderKey($this->aid, (string)$m['provider'], $cfg);
        $provider = \ai\AiFactory::create($this->aid, (string)$m['provider'], $cfg);
        if (!$provider) $provider = \ai\AiFactory::create($this->aid, 'bailian', $cfg);
        if (!$provider) return $this->json(['status' => 0, 'msg' => '服务商驱动不可用']);
        if ($type === 'image') {
            $size = trim((string)input('post.size', '1024*1024'));
            $rs = $provider->generateImage($prompt, ['model' => $modelId, 'count' => $count, 'size' => $size, 'ref_images' => $refUrls]);
        } else {
            $resolution = trim((string)input('post.resolution', '720P'));
            $ratio = trim((string)input('post.ratio', '16:9'));
            $rs = $provider->generateVideo($prompt, ['model' => $modelId, 'resolution' => $resolution, 'ratio' => $ratio, 'duration' => $duration, 'ref_images' => $refUrls]);
        }
        if (empty($rs['status'])) return $this->json(['status' => 0, 'msg' => '生成失败：' . ($rs['msg'] ?? '')]);
        $taskId = (string)($rs['task_id'] ?? '');
        $urls = $rs['urls'] ?? [];
        // 同步已出结果：落盘＋扣费
        if (!empty($urls)) {
            $saved = $this->_saveGenOutputs($urls, $type);
            $this->_chargeGen($mid, $isAdmin, $need, $taskId ?: ('gen' . time()), $m['name'], $type);
            return $this->json(['status' => 1, 'msg' => '生成完成', 'data' => ['task_status' => 'SUCCEEDED', 'urls' => $saved, 'charged' => $need]]);
        }
        // 异步：记录待结算任务（task_id→mid/model/need），前端轮询 createTaskStatus
        if ($taskId !== '') {
            cache('ot_gen_task_' . $taskId, ['mid' => $mid, 'admin' => $isAdmin ? 1 : 0, 'model_id' => $modelId, 'model_name' => $m['name'], 'type' => $type, 'need' => $need, 'count' => $count, 'duration' => $duration], 3600);
            return $this->json(['status' => 1, 'msg' => '任务已提交', 'data' => ['task_status' => 'PENDING', 'task_id' => $taskId, 'need' => $need]]);
        }
        return $this->json(['status' => 0, 'msg' => '生成无结果']);
    }

    /** 创作生成·异步任务轮询（登录会员/管理员）POST task_id */
    public function createTaskStatus()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        $isAdmin = session('?ADMIN_LOGIN');
        if ($mid <= 0 && !$isAdmin) return $this->json(['status' => 0, 'msg' => '请先登录']);
        $taskId = trim((string)input('post.task_id', ''));
        if ($taskId === '') return $this->json(['status' => 0, 'msg' => '参数错误']);
        $meta = cache('ot_gen_task_' . $taskId);
        if (!is_array($meta)) return $this->json(['status' => 0, 'msg' => '任务不存在或已过期']);
        $m = Db::name('ai_model')->where('aid', $this->aid)->where('model_id', $meta['model_id'])->find();
        if (!$m) return $this->json(['status' => 0, 'msg' => '模型不存在']);
        $cfg = \ai\AiHelper::getConfig($this->aid, 0);
        $cfg = \ai\AiHelper::applyProviderKey($this->aid, (string)$m['provider'], $cfg);
        $provider = \ai\AiFactory::create($this->aid, (string)$m['provider'], $cfg);
        if (!$provider) $provider = \ai\AiFactory::create($this->aid, 'bailian', $cfg);
        if (!$provider) return $this->json(['status' => 0, 'msg' => '服务商驱动不可用']);
        $q = $provider->queryTask($taskId);
        $st = (string)($q['task_status'] ?? 'UNKNOWN');
        if ($st === 'SUCCEEDED') {
            $saved = $this->_saveGenOutputs($q['urls'] ?? [], $meta['type']);
            $this->_chargeGen(intval($meta['mid']), intval($meta['admin']) === 1, intval($meta['need']), $taskId, $meta['model_name'], $meta['type']);
            cache('ot_gen_task_' . $taskId, null);
            return $this->json(['status' => 1, 'data' => ['task_status' => 'SUCCEEDED', 'urls' => $saved, 'charged' => intval($meta['need'])]]);
        }
        if (in_array($st, ['FAILED', 'UNKNOWN'], true)) {
            cache('ot_gen_task_' . $taskId, null);
            return $this->json(['status' => 1, 'data' => ['task_status' => 'FAILED', 'msg' => $q['msg'] ?? '生成失败']]);
        }
        return $this->json(['status' => 1, 'data' => ['task_status' => 'PENDING']]);
    }

    /** 创作生成产物落盘（图片魔数校验；视频直存） */
    private function _saveGenOutputs($urls, $type)
    {
        $saved = [];
        foreach ((array)$urls as $u) {
            $u = (string)$u;
            if ($u === '') continue;
            if ($type === 'image') {
                $b64 = NodeToolClient::imageToBase64($this->aid, $u);
                if ($b64 === false) continue;
                $path = NodeToolClient::saveOutputImage($this->aid, $b64, 'image/png');
                if ($path !== false) $saved[] = PRE_URL . '/' . ltrim($path, '/');
            } else {
                // 视频：直接 curl 下载（imageToBase64 仅接受图片魔数）
                $ch = curl_init($u);
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_FOLLOWLOCATION => true, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false]);
                $raw = curl_exec($ch);
                $hc = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($raw === false || $hc >= 400 || strlen($raw) < 64) continue;
                // mp4 魔数校验（ftyp box）
                if (strpos(substr($raw, 0, 32), 'ftyp') === false) continue;
                $dir = ROOT_PATH . 'upload/' . $this->aid . '/photo/' . date('Ym') . '/';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $name = date('d_His') . bin2hex(random_bytes(4)) . '.mp4';
                if (@file_put_contents($dir . $name, $raw) !== false) {
                    $saved[] = PRE_URL . '/upload/' . $this->aid . '/photo/' . date('Ym') . '/' . $name;
                }
            }
        }
        return $saved;
    }

    /** 创作生成扣费（幂等按 task_id；管理员豁免） */
    private function _chargeGen($mid, $isAdmin, $need, $taskId, $modelName, $type)
    {
        if ($isAdmin || $mid <= 0 || $need <= 0) return;
        $dup = Db::name('ai_token_log')->where('uid', $mid)->where('module', 'ot_create')->where('task_id', $taskId)->find();
        if ($dup) return;
        \app\common\Member::addAiToken($this->aid, $mid, -$need, 'consume', 'ot_create', 0, '创作工具·' . ($type === 'video' ? '视频' : '图片') . '生成(' . $modelName . ')', $taskId, 'completed', '');
    }

    /** 将示例工作流导入为用户工作流并返回画布地址（登录会员/管理员） */
    public function importExample()
    {
        $sid = \think\facade\Session::getId();
        $mid = intval(cache($sid . '_mid'));
        if ($mid <= 0 && !session('?ADMIN_LOGIN')) return $this->json(['status' => 0, 'msg' => '请先登录']);
        $pkg = trim((string)input('post.package', ''));
        $file = trim((string)input('post.file', ''));
        $name = trim((string)input('post.name', ''));
        if ($pkg === '' || $file === '') return $this->json(['status' => 0, 'msg' => '参数错误']);
        $r = NodeToolClient::createFromExample($this->aid, $pkg, $file, $name);
        if (empty($r['status'])) return $this->json(['status' => 0, 'msg' => isset($r['msg']) ? $r['msg'] : '导入失败']);
        $id = $r['data']['id'];
        return $this->json(['status' => 1, 'msg' => '已添加到我的画布', 'data' => ['id' => $id, 'canvas_url' => '/index.php?s=/photo_auth/otCanvas&aid=' . $this->aid . '&id=' . $id]]);
    }

    /**
     * 创建生成订单（支持多模板批量提交）
     * POST template_ids（逗号分隔或数组,多选）| template_id（单选兼容）,
     *      photo（本站图片路径或完整URL）, privacy_version（隐私协议版本,同意留证）
     * 多模板整体原子语义：任一模板失效/数量不匹配/点数不足 → 整体拒绝，不产生部分成功
     * 免费/点数单：直接进入待生成并触发；金额单：合并为一个 payorder（金额=合计）由前端唤起支付
     */
    public function createOrder()
    {
        $this->requireLogin();
        // 多选模板契约：template_ids 优先（数组或逗号分隔字符串），单 template_id 兼容；去重+单次上限10
        $templateIds = [];
        $idsRaw = input('post.template_ids/a', []);
        foreach (is_array($idsRaw) ? $idsRaw : [] as $v) {
            foreach (explode(',', (string)$v) as $vv) {
                $vv = intval(trim($vv));
                if ($vv > 0 && !in_array($vv, $templateIds, true)) $templateIds[] = $vv;
            }
        }
        $templateId = intval(input('post.template_id', 0));
        if (!$templateIds && $templateId > 0) $templateIds = [$templateId];
        if (!$templateIds) return $this->json(['status' => 0, 'msg' => '请选择模板']);
        if (count($templateIds) > 10) return $this->json(['status' => 0, 'msg' => '一次最多选择10个模板']);
        $photo      = trim(input('post.photo', ''));
        $photos     = input('post.photos/a', []);
        $privacyVersion = trim(input('post.privacy_version', ''));
        // 多照片契约：photos 数组优先；单 photo 兼容
        $photoList = [];
        if (is_array($photos) && count($photos) > 0) {
            foreach ($photos as $p) { $p = trim((string)$p); if ($p !== '') $photoList[] = $p; }
        } elseif ($photo !== '') {
            $photoList[] = $photo;
        }
        if (count($photoList) === 0) {
            return $this->json(['status' => 0, 'msg' => '参数错误']);
        }
        // 合规红线：必须携带隐私协议同意版本（前端弹窗点同意后才传）
        if ($privacyVersion === '') {
            return $this->json(['status' => 0, 'msg' => '请先阅读并同意隐私协议']);
        }

        // 拉取所选模板并整体预检（原子语义：任一失败整体拒绝，避免部分成功带来的支付/退款复杂态）
        $tpls = Db::name('photo_template')->where('aid', $this->aid)->where('status', 1)
            ->where('id', 'in', $templateIds)->select()->toArray();
        $tplMap = [];
        foreach ($tpls as $t) $tplMap[intval($t['id'])] = $t;
        $pointNeed = 0; // 点数单合计（余额一次性预检）
        foreach ($templateIds as $tid) {
            if (!isset($tplMap[$tid])) {
                return $this->json(['status' => 0, 'msg' => '所选模板不存在或已下架，请刷新重选']);
            }
            $tpl = $tplMap[$tid];
            // 照片数量契约：多照片模板必须足额
            $needCount = max(1, intval(isset($tpl['photo_count']) ? $tpl['photo_count'] : 1));
            if (count($photoList) !== $needCount) {
                return $this->json(['status' => 0, 'msg' => '「' . $tpl['name'] . '」需要' . $needCount . '张照片，请单独下单']);
            }
            if (isset($tpl['charge_mode']) && $tpl['charge_mode'] === 'point') {
                $pointPrice = intval(isset($tpl['point_price']) ? $tpl['point_price'] : 0);
                if ($pointPrice <= 0) {
                    return $this->json(['status' => 0, 'msg' => '「' . $tpl['name'] . '」点数价格未配置']);
                }
                $pointNeed += $pointPrice;
            }
        }
        // 归一化：签名URL→站内私有相对路径（避免签名30分钟过期影响重试/对账，且缩短存储）
        foreach ($photoList as &$p) {
            if (strpos($p, '/index.php?s=/ApiPhotoWebhook/photoUrl') !== false) {
                $q = [];
                parse_str((string)parse_url(html_entity_decode($p, ENT_QUOTES, 'UTF-8'), PHP_URL_QUERY), $q);
                $rel = isset($q['p']) ? trim((string)$q['p']) : '';
                if ($rel === '' || strpos($rel, 'upload/ot_private/' . intval($this->mid) . '/') !== 0 || strpos($rel, '..') !== false) {
                    return $this->json(['status' => 0, 'msg' => '照片无效，请重新上传']);
                }
                $p = $rel;
            }
        }
        unset($p);
        // 逐张可访问性预检（不读全量字节，仅确认可拉回本地）
        foreach ($photoList as $p) {
            if (!\app\common\Pic::tolocal($p, $this->aid)) {
                return $this->json(['status' => 0, 'msg' => '照片无效，请重新上传']);
            }
        }
        $photo = count($photoList) === 1 ? $photoList[0] : json_encode($photoList, JSON_UNESCAPED_SLASHES);

        // ===== 点数计费：余额合计预检（不足整体拒绝，与单模板预检→建单语义一致） =====
        if ($pointNeed > 0) {
            $member = Db::name('member')->where('aid', $this->aid)->where('id', $this->mid)->field('id,ai_tokens')->find();
            $balance = intval($member ? $member['ai_tokens'] : 0);
            if ($balance < $pointNeed) {
                return $this->json(['status' => 0, 'need_recharge' => 1, 'msg' => 'Token余额不足',
                    'data' => ['balance' => $balance, 'point_price' => $pointNeed]]);
            }
        }

        // ===== 逐单建单：免费/点数单即时触发；金额单入列，最后合并一个支付单 =====
        $orders = [];    // 返回明细（前端逐单展示/跳转）
        $first = null;   // 首单（单模板时兼容旧返回字段）
        $moneyList = []; // 金额待支付单
        $moneyTotal = 0.0;
        foreach ($templateIds as $tid) {
            $tpl = $tplMap[$tid];
            $chargeMode = (isset($tpl['charge_mode']) && $tpl['charge_mode'] === 'point') ? 'point' : 'money';
            $pointPrice = intval(isset($tpl['point_price']) ? $tpl['point_price'] : 0);
            $ordernum = 'P' . date('ymdHis') . rand(10000, 99999);
            $order = [
                'aid'           => $this->aid,
                'bid'           => $tpl['bid'],
                'mid'           => $this->mid,
                'ordernum'      => $ordernum,
                'template_id'   => $tpl['id'],
                'template_name' => $tpl['name'],
                'workflow_id'   => $tpl['workflow_id'],
                'params'        => (string)$tpl['params_map'],
                'source_image'  => $photo,
                'price'         => $chargeMode === 'point' ? 0 : $tpl['price'],
                'point_cost'    => $chargeMode === 'point' ? $pointPrice : 0,
                'status'        => 0,
                'media_type'    => $tpl['media_type'] === 'video' ? 'video' : 'photo',
                'privacy_version' => $privacyVersion,
                'consent_time'  => time(),
                'createtime'    => time(),
            ];
            $orderId = Db::name('photo_order')->insertGetId($order);
            $row = [
                'orderid'       => $orderId,
                'ordernum'      => $ordernum,
                'template_id'   => intval($tpl['id']),
                'template_name' => $tpl['name'],
                'mode'          => $chargeMode === 'point' ? 'point' : (floatval($tpl['price']) <= 0 ? 'free' : 'money'),
            ];
            if ($first === null) $first = $row;
            // 点数单：预扣（task_id=ordernum 幂等）→ 直接触发；扣失败则关单不触发
            if ($chargeMode === 'point') {
                $rs = \app\common\Member::addAiToken($this->aid, $this->mid, -$pointPrice, 'consume', 'ot_template', $orderId, '模板生成:' . $tpl['name'], $ordernum);
                if (!is_array($rs) || $rs['status'] != 1) {
                    Db::name('photo_order')->where('id', $orderId)->update(['status' => 4, 'error_msg' => '点数扣减失败', 'finish_time' => time()]);
                    $row['fail'] = 1;
                    $row['error'] = 'Token余额不足';
                } else {
                    self::markPaidAndTrigger($orderId);
                    $row['point_cost'] = $pointPrice;
                    $row['balance'] = intval($rs['after']);
                }
                $orders[] = $row;
                continue;
            }
            // 免费模板：直接进入待生成并异步触发
            if (floatval($tpl['price']) <= 0) {
                self::markPaidAndTrigger($orderId);
                $row['free'] = 1;
                $orders[] = $row;
                continue;
            }
            // 付费模板：入列合并支付（Payorder 最后统一创建，多个 photo_order 共享同一 payorderid）
            $row['price'] = floatval($tpl['price']);
            $orders[] = $row;
            $moneyList[] = $row;
            $moneyTotal += floatval($tpl['price']);
        }

        // 全部失败（点数并发扣减失败等极端场景）：整体报错
        $okCount = 0;
        foreach ($orders as $row) if (empty($row['fail'])) $okCount++;
        if ($okCount === 0) {
            return $this->json(['status' => 0, 'need_recharge' => 1, 'msg' => 'Token余额不足',
                'data' => ['balance' => intval(Db::name('member')->where('id', $this->mid)->value('ai_tokens')), 'point_price' => $pointNeed, 'orders' => $orders]]);
        }

        // 金额单合并为一个支付订单（复用现有支付通道，type=photo 不侵入既有路由；
        // orderid/ordernum 取首单，bid 取首单模板商户；退款/巡检均按单份额幂等处理，天然兼容）
        $payorderid = 0;
        if ($moneyList) {
            $firstMoney = $moneyList[0];
            $title = count($moneyList) > 1
                ? 'AI照相馆-' . count($moneyList) . '个模板'
                : 'AI照相馆-' . $firstMoney['template_name'];
            $payorderid = \app\model\Payorder::createorder(
                $this->aid, $tplMap[$firstMoney['template_id']]['bid'], $this->mid, 'photo',
                $firstMoney['orderid'], $firstMoney['ordernum'], $title, $moneyTotal
            );
            $moneyIds = array_column($moneyList, 'orderid');
            Db::name('photo_order')->where('id', 'in', $moneyIds)->update(['payorderid' => $payorderid]);
            foreach ($orders as &$row) {
                if (in_array($row['orderid'], $moneyIds)) $row['payorderid'] = $payorderid;
            }
            unset($row);
        }

        $data = [
            'orders'   => $orders,
            'count'    => $okCount,
            'orderid'  => $first ? $first['orderid'] : 0,
            'ordernum' => $first ? $first['ordernum'] : '',
        ];
        // 单模板：兼容旧返回字段（旧版前端/小程序沿用）
        if (count($orders) === 1) {
            $row = $orders[0];
            if (!empty($row['free'])) $data['free'] = 1;
            if ($row['mode'] === 'point' && isset($row['point_cost'])) {
                $data['point'] = 1;
                $data['point_cost'] = $row['point_cost'];
                $data['balance'] = $row['balance'];
            }
        }
        if ($payorderid > 0) $data['payorderid'] = $payorderid;
        return $this->json(['status' => 1, 'msg' => '提交成功', 'data' => $data]);
    }

    /**
     * 支付确认（前端支付成功回跳调用；幂等，零侵入旁路）
     * POST orderid
     * 多模板合并支付：支付到账后推进同一支付单下本会员全部待支付订单
     */
    public function paynotify()
    {
        $this->requireLogin();
        $orderId = intval(input('post.orderid', 0));
        $order = $this->_getMyOrder($orderId);
        if (!$order) return $this->json(['status' => 0, 'msg' => '订单不存在']);

        // 待支付状态：检查 payorder 是否已支付
        if ($order['status'] == 0) {
            if ($order['payorderid'] <= 0) return $this->json(['status' => 0, 'msg' => '订单未关联支付单']);
            $payorder = Db::name('payorder')->where('aid', $this->aid)->where('id', $order['payorderid'])->find();
            if (!$payorder || $payorder['status'] != 1) {
                return $this->json(['status' => 1, 'data' => ['order_status' => 0, 'msg' => '支付确认中']]);
            }
            // 同一支付单下本会员全部待支付订单一并推进（含自身；markPaidAndTrigger 幂等）
            $sibIds = Db::name('photo_order')->where('aid', $this->aid)->where('mid', $this->mid)
                ->where('payorderid', $order['payorderid'])->where('status', 0)->column('id');
            foreach ($sibIds as $sibId) self::markPaidAndTrigger($sibId);
            if (!$sibIds) self::markPaidAndTrigger($orderId);
        }
        return $this->json(['status' => 1, 'data' => ['order_status' => 1]]);
    }

    /**
     * 订单状态查询（前端轮询；含补偿触发：已支付但 60s 未派发则当场补发）
     * POST orderid
     */
    public function status()
    {
        $this->requireLogin();
        $orderId = intval(input('post.orderid', 0));
        $order = $this->_getMyOrder($orderId);
        if (!$order) return $this->json(['status' => 0, 'msg' => '订单不存在']);

        // 补偿：已支付待生成且超 60s 未派发（异步触发丢失场景兜底）
        if ($order['status'] == 1 && $order['trigger_time'] > 0 && time() - $order['trigger_time'] > 60
            && $order['retry_count'] < 2) {
            NodeToolClient::asyncTrigger($this->aid, $orderId);
            Db::name('photo_order')->where('id', $orderId)->inc('retry_count')->update();
        }

        // P1 对账恢复：生成中但 webhook 进程丢失（FPM 超时）→ 按引擎 job 状态收尾
        if ($order['status'] == 2 && $order['trigger_time'] > 0 && time() - $order['trigger_time'] > 90) {
            $this->_recoverFromEngine($order);
            $order = $this->_getMyOrder($orderId);
        }

        $statusMap = [0 => '待支付', 1 => '排队中', 2 => '生成中', 3 => '生成完成', 4 => '生成失败', 5 => '已退款'];
        return $this->json(['status' => 1, 'data' => [
            'order_status' => intval($order['status']),
            'status_text'  => isset($statusMap[$order['status']]) ? $statusMap[$order['status']] : '未知',
            'payorderid'   => intval($order['payorderid']),
            'media_type'   => $order['media_type'] === 'video' ? 'video' : 'photo',
            'error_msg'    => (string)$order['error_msg'],
        ]]);
    }

    /**
     * 获取成品（status=3 可取）
     * POST orderid
     */
    public function result()
    {
        $this->requireLogin();
        $orderId = intval(input('post.orderid', 0));
        $order = $this->_getMyOrder($orderId);
        if (!$order) return $this->json(['status' => 0, 'msg' => '订单不存在']);
        if (intval($order['isdel']) == 1) return $this->json(['status' => 0, 'msg' => '记录已删除']);
        if ($order['status'] != 3) {
            return $this->json(['status' => 0, 'msg' => '成品尚未就绪']);
        }
        // 视频单：返回视频地址（封面帧可选）；图片单：返回图片地址
        $isVideo = ($order['media_type'] === 'video');
        if ($isVideo && !$order['output_video']) {
            return $this->json(['status' => 0, 'msg' => '成品尚未就绪']);
        }
        if (!$isVideo && !$order['output_image']) {
            return $this->json(['status' => 0, 'msg' => '成品尚未就绪']);
        }
        $data = [
            'url'        => PRE_URL . '/' . ltrim($isVideo ? $order['output_video'] : $order['output_image'], '/'),
            'meta'       => json_decode($order['output_meta'] ? $order['output_meta'] : '{}', true),
            'template'   => $order['template_name'],
            'media_type' => $isVideo ? 'video' : 'photo',
        ];
        if ($isVideo) $data['poster'] = $order['output_image'] ? PRE_URL . '/' . ltrim($order['output_image'], '/') : '';
        return $this->json(['status' => 1, 'data' => $data]);
    }

    /**
     * 我的生成记录（作品列表）
     * POST page
     */
    public function orders()
    {
        $this->requireLogin();
        $page = max(1, intval(input('post.page', 1)));
        $list = Db::name('photo_order')
            ->where('aid', $this->aid)
            ->where('mid', $this->mid)
            ->where('isdel', 0)
            ->field('id,ordernum,template_name,template_id,price,status,payorderid,output_image,output_video,media_type,error_msg,createtime,finish_time')
            ->order('id desc')
            ->page($page, 20)
            ->select()
            ->toArray();
        $statusMap = [0 => '待支付', 1 => '排队中', 2 => '生成中', 3 => '生成完成', 4 => '生成失败', 5 => '已退款'];
        foreach ($list as &$v) {
            $v['price'] = floatval($v['price']);
            $v['status_text'] = isset($statusMap[$v['status']]) ? $statusMap[$v['status']] : '未知';
            $isVideo = ($v['media_type'] === 'video');
            // 视频单：output_url 指向视频（可加 poster 封面帧）；图片单：指向图片
            $mainField = $isVideo ? $v['output_video'] : $v['output_image'];
            $v['output_url'] = $mainField ? PRE_URL . '/' . ltrim($mainField, '/') : '';
            $v['output_type'] = $isVideo ? 'video' : 'image';
            if ($isVideo) $v['poster_url'] = $v['output_image'] ? PRE_URL . '/' . ltrim($v['output_image'], '/') : '';
            unset($v['output_image'], $v['output_video']);
        }
        return $this->json(['status' => 1, 'data' => ['list' => $list]]);
    }

    /**
     * 删除记录（合规删除入口：软删行 + 物理删除源图与成品文件）
     * POST orderid
     */
    public function delete()
    {
        $this->requireLogin();
        $orderId = intval(input('post.orderid', 0));
        $order = $this->_getMyOrder($orderId);
        if (!$order) return $this->json(['status' => 0, 'msg' => '订单不存在']);
        if (intval($order['isdel']) == 1) return $this->json(['status' => 1, 'msg' => '已删除']);
        if ($order['status'] == 2) return $this->json(['status' => 0, 'msg' => '生成中订单请稍后再删除']);

        // 物理删除本模块资产（源图+成品图+成品视频；上传目录属 photo 模块自有数据）
        // source_image 可能是多照片 JSON 数组
        $srcFiles = [];
        $srcRaw = trim((string)$order['source_image']);
        if ($srcRaw !== '' && $srcRaw[0] === '[') {
            $arr = json_decode($srcRaw, true);
            if (is_array($arr)) foreach ($arr as $p) { $p = trim((string)$p); if ($p !== '') $srcFiles[] = $p; }
        } elseif ($srcRaw !== '') {
            $srcFiles[] = $srcRaw;
        }
        foreach ([$srcFiles, [trim((string)$order['output_image'])], [trim((string)$order['output_video'])]] as $vals) {
            foreach ($vals as $val) {
                if ($val === '') continue;
                $path = preg_replace('/^https?:\/\/[^\/]+\//i', '', $val);
                // 签名URL：提取 p 参数指向的私有路径
                if (strpos($path, 'index.php?s=/ApiPhotoWebhook/photoUrl') !== false) {
                    $q = [];
                    parse_str((string)parse_url($val, PHP_URL_QUERY), $q);
                    $path = isset($q['p']) ? (string)$q['p'] : '';
                    if ($path === '') continue;
                }
                $file = ROOT_PATH . ltrim($path, '/');
                if (is_file($file)) @unlink($file);
            }
        }
        Db::name('photo_order')->where('id', $orderId)->update([
            'isdel'      => 1,
            'deletetime' => time(),
        ]);
        return $this->json(['status' => 1, 'msg' => '删除成功']);
    }

    /**
     * P1 照片上传（会员态；格式/大小/分辨率校验；私有目录存储）
     * POST file（multipart）；返回站内私有路径，供 createOrder 使用
     */
    public function upload()
    {
        $this->requireLogin();
        $file = request()->file('file');
        if (!$file) return $this->json(['status' => 0, 'msg' => '请选择照片']);
        $info = isset($_FILES['file']) ? $_FILES['file'] : null;
        if (!$info || intval($info['error']) !== 0) return $this->json(['status' => 0, 'msg' => '上传失败，请重试']);
        $size = intval($info['size']);
        if ($size <= 0 || $size > 10 * 1024 * 1024) {
            return $this->json(['status' => 0, 'msg' => '照片大小需在10MB以内']);
        }
        $ext = strtolower(pathinfo($info['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return $this->json(['status' => 0, 'msg' => '仅支持 JPG/PNG/WebP 格式']);
        }
        $tmp = $info['tmp_name'];
        $dim = @getimagesize($tmp);
        if (!$dim || min($dim[0], $dim[1]) < 512) {
            return $this->json(['status' => 0, 'msg' => '照片分辨率过低（最短边需≥512像素）']);
        }
        $dir = ROOT_PATH . 'upload/ot_private/' . intval($this->mid) . '/';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $name = date('ymdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        if (!@move_uploaded_file($tmp, $dir . $name)) {
            // CLI/测试场景兜底
            if (!@rename($tmp, $dir . $name)) {
                return $this->json(['status' => 0, 'msg' => '照片保存失败']);
            }
        }
        $rel = 'upload/ot_private/' . intval($this->mid) . '/' . $name;
        return $this->json(['status' => 1, 'msg' => '上传成功', 'data' => ['path' => $rel]]);
    }

    /**
     * 为私有照片生成属主签名 URL（读取端点在无登录态的 ApiPhotoWebhook/photoUrl）
     * POST path
     */
    public function signPhoto()
    {
        $this->requireLogin();
        // 原生 $_POST 取路径，避免全局过滤器转义（路径含私有目录前缀，无注入面）
        $p = trim((string)(isset($_POST['path']) ? $_POST['path'] : input('post.path', '')));
        if (strpos($p, 'upload/ot_private/' . intval($this->mid) . '/') !== 0 || strpos($p, '..') !== false) {
            return $this->json(['status' => 0, 'msg' => '照片路径无效']);
        }
        $cfg = NodeToolClient::getConfig($this->aid);
        $secret = $cfg ? (string)$cfg['webhook_secret'] : '';
        if ($secret === '') return $this->json(['status' => 0, 'msg' => '服务未配置']);
        $exp = time() + 1800;
        $sign = md5($p . '|' . $this->mid . '|' . $exp . '|' . $secret);
        $url = PRE_URL . '/index.php?s=/ApiPhotoWebhook/photoUrl&aid=' . $this->aid . '&p=' . urlencode($p) . '&mid=' . $this->mid . '&exp=' . $exp . '&sign=' . $sign;
        return $this->json(['status' => 1, 'data' => ['url' => $url]]);
    }

    /**
     * P1 对账恢复：webhook 进程被 FPM 超时杀死后，按引擎 job 状态收尾订单
     * completed→取产物落盘完成；failed/cancelled→失败退点；running→继续等待；超15分钟→失败退点
     */
    private function _recoverFromEngine($order)
    {
        $orderId = intval($order['id']);
        $job = null;
        if (!empty($order['job_id'])) {
            $job = NodeToolClient::getJob($this->aid, $order['job_id']);
        }
        if (!$job) {
            $job = NodeToolClient::findRecentJob($this->aid, $order['workflow_id'], $order['trigger_time']);
        }
        if (!$job) {
            if (time() - intval($order['trigger_time']) > 900) {
                $this->_failRefund($order, '生成超时（引擎无对应任务）');
            }
            return;
        }
        $st = isset($job['status']) ? $job['status'] : '';
        if ($st === 'completed') {
            $full = NodeToolClient::getJob($this->aid, $job['id']);
            $outputs = ($full && isset($full['outputs'])) ? $full['outputs'] : null;
            $isVideo = $order['media_type'] === 'video';
            $saved = false;
            if ($isVideo) {
                $video = NodeToolClient::extractFirstVideo($outputs);
                if ($video && $video['mode'] === 'b64') {
                    $p = NodeToolClient::saveOutputVideo($this->aid, $video);
                    if ($p !== false) {
                        Db::name('photo_order')->where('id', $orderId)->update([
                            'status' => 3, 'output_video' => $p, 'job_id' => $job['id'],
                            'finish_time' => time(), 'error_msg' => '']);
                        $saved = true;
                    }
                } elseif ($video && $video['mode'] === 'url') {
                    $p = NodeToolClient::saveOutputVideo($this->aid, $video);
                    if ($p !== false) {
                        Db::name('photo_order')->where('id', $orderId)->update([
                            'status' => 3, 'output_video' => $p, 'job_id' => $job['id'],
                            'finish_time' => time(), 'error_msg' => '']);
                        $saved = true;
                    }
                }
                if (!$saved) {
                    // 输出为资产引用：解析 asset:// 下载落盘
                    $ref = self::_firstAssetRef($outputs, 'video');
                    if ($ref) {
                        $bin = NodeToolClient::fetchAssetBytes($this->aid, $ref);
                        if ($bin !== false && strlen($bin) > 1024 && substr($bin, 4, 4) === 'ftyp') {
                            $dir = 'upload/' . $this->aid . '/photo/video/' . date('Ym');
                            if (!is_dir(ROOT_PATH . $dir)) @mkdir(ROOT_PATH . $dir, 0755, true);
                            $file = date('d_His') . rand(100000, 999999) . '.mp4';
                            if (@file_put_contents(ROOT_PATH . $dir . '/' . $file, $bin) !== false) {
                                Db::name('photo_order')->where('id', $orderId)->update([
                                    'status' => 3, 'output_video' => $dir . '/' . $file, 'job_id' => $job['id'],
                                    'finish_time' => time(), 'error_msg' => '']);
                                $saved = true;
                            }
                        }
                    }
                }
                if (!$saved) $this->_failRefund($order, '引擎已完成但产物提取失败');
            } else {
                $img = NodeToolClient::extractFirstImage($outputs);
                if ($img) {
                    $p = NodeToolClient::saveOutputImage($this->aid, $img['data'], $img['mime']);
                    if ($p !== false) {
                        Db::name('photo_order')->where('id', $orderId)->update([
                            'status' => 3, 'output_image' => $p, 'job_id' => $job['id'],
                            'finish_time' => time(), 'error_msg' => '']);
                        $saved = true;
                    }
                }
                if (!$saved) {
                    $ref = self::_firstAssetRef($outputs, 'image');
                    if ($ref) {
                        $bin = NodeToolClient::fetchAssetBytes($this->aid, $ref);
                        if ($bin !== false) {
                            $p = NodeToolClient::saveOutputImage($this->aid, base64_encode($bin), 'image/jpeg');
                            if ($p !== false) {
                                Db::name('photo_order')->where('id', $orderId)->update([
                                    'status' => 3, 'output_image' => $p, 'job_id' => $job['id'],
                                    'finish_time' => time(), 'error_msg' => '']);
                                $saved = true;
                            }
                        }
                    }
                }
                if (!$saved) $this->_failRefund($order, '引擎已完成但产物提取失败');
            }
            if ($saved) writeLog('photo order recovered id=' . $orderId . ' job=' . $job['id'], 'photo');
            return;
        }
        if ($st === 'failed' || $st === 'cancelled') {
            $this->_failRefund($order, '引擎任务失败:' . mb_substr(isset($job['error']) ? (string)$job['error'] : '', 0, 300));
            return;
        }
        // running/queued：继续等待，超 15 分钟兜底失败
        if (time() - intval($order['trigger_time']) > 900) {
            $this->_failRefund($order, '生成超时');
        }
    }

    /** 从 outputs 中找第一个资产引用（asset:// 或 /api/storage/） */
    private static function _firstAssetRef($outputs, $kind)
    {
        if (!is_array($outputs)) return null;
        $walk = function ($v) use (&$walk, $kind) {
            if (is_string($v)) {
                if (strpos($v, 'asset://') === 0 || strpos($v, '/api/storage/') === 0) return $v;
                return null;
            }
            if (is_array($v)) {
                if (isset($v['type']) && $v['type'] !== $kind) return null;
                foreach ($v as $x) { $r = $walk($x); if ($r) return $r; }
            }
            return null;
        };
        return $walk($outputs);
    }

    /** 失败 + 退点/退款（复用 webhook 同款语义） */
    private function _failRefund($order, $msg)
    {
        $orderId = intval($order['id']);
        Db::name('photo_order')->where('id', $orderId)->update([
            'status' => 4, 'error_msg' => mb_substr($msg, 0, 480), 'finish_time' => time(),
        ]);
        $pointCost = intval(isset($order['point_cost']) ? $order['point_cost'] : 0);
        if ($pointCost > 0 && intval($order['refund_status']) == 0) {
            $rs = \app\common\Member::addAiToken($this->aid, intval($order['mid']), $pointCost, 'refund', 'ot_template', $orderId, '模板生成失败退点', (string)$order['ordernum']);
            if (is_array($rs) && $rs['status'] == 1) {
                Db::name('photo_order')->where('id', $orderId)->update(['refund_status' => 1, 'refund_time' => time(), 'status' => 5]);
            } else {
                Db::name('photo_order')->where('id', $orderId)->update(['refund_status' => 2]);
            }
        } elseif (intval($order['refund_status']) == 0 && floatval($order['price']) <= 0) {
            Db::name('photo_order')->where('id', $orderId)->update(['refund_status' => 1, 'refund_time' => time(), 'status' => 5]);
        }
        writeLog('photo order fail-refund id=' . $orderId . ' msg=' . $msg, 'photo');
    }

    // ================== 内部方法 ==================

    /**
     * 标记已支付并异步触发生成（幂等：仅 status=0 时推进）
     */
    public static function markPaidAndTrigger($orderId)
    {
        $order = Db::name('photo_order')->where('id', $orderId)->find();
        if (!$order || $order['status'] != 0) return false;
        Db::name('photo_order')->where('id', $orderId)->update([
            'status' => 1, 'trigger_time' => time(),
        ]);
        NodeToolClient::asyncTrigger($order['aid'], $orderId);
        return true;
    }

    /**
     * 取当前会员自己的订单（aid+mid 隔离红线）
     */
    private function _getMyOrder($orderId)
    {
        return Db::name('photo_order')
            ->where('aid', $this->aid)
            ->where('mid', $this->mid)
            ->where('id', intval($orderId))
            ->find();
    }
}
