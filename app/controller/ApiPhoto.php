<?php
// +----------------------------------------------------------------------
// | AI照相馆 — C 端接口（P1 中台 photo 模块）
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
     * 只输出启用节点：一级平铺 + child_ids + children（完整两级树），推荐分类优先归入推荐分组
     * 过滤引擎不可达影响：纯本站表查询，无引擎依赖
     */
    public function categories()
    {
        $cates = Db::name('photo_category')->where('aid', $this->aid)->where('status', 1)
            ->field('id,pid,name,is_recommend')->order('sort desc,id asc')->select()->toArray();
        $locs = Db::name('photo_location')->where('aid', $this->aid)->where('status', 1)
            ->field('id,pid,name')->order('sort desc,id asc')->select()->toArray();
        return $this->json(['status' => 1, 'data' => [
            'categories' => $this->buildCateTree($cates, true),
            'locations'  => $this->buildCateTree($locs),
        ]]);
    }

    /** 树行集合 → 一级节点 + child_ids + children；创作分类将推荐节点置顶 */
    private function buildCateTree($rows, $withRecommend = false)
    {
        $childMap = [];
        $rowMap = [];
        foreach ($rows as $r) {
            $id = intval($r['id']);
            $rowMap[$id] = $r;
            if (intval($r['pid']) > 0) $childMap[intval($r['pid'])][] = $id;
        }
        $recommended = [];
        if ($withRecommend) {
            foreach ($rows as $r) if (!empty($r['is_recommend'])) $recommended[intval($r['id'])] = true;
        }
        $isRecommendedRoot = function ($id) use ($recommended, $rowMap) {
            if (!isset($recommended[$id])) return false;
            $pid = intval($rowMap[$id]['pid']);
            $seen = [];
            while ($pid > 0 && !isset($seen[$pid])) {
                if (isset($recommended[$pid])) return false;
                $seen[$pid] = true;
                $pid = isset($rowMap[$pid]) ? intval($rowMap[$pid]['pid']) : 0;
            }
            return true;
        };
        $l1 = [];
        foreach ($rows as $r) {
            $id = intval($r['id']);
            $isRoot = $isRecommendedRoot($id) || (!$withRecommend && intval($r['pid']) === 0);
            if ($withRecommend && !$isRecommendedRoot($id) && intval($r['pid']) === 0 && empty($r['is_recommend'])) $isRoot = true;
            if (!$isRoot) continue;
            $children = [];
            foreach (isset($childMap[$id]) ? $childMap[$id] : [] as $cid) {
                // 已推荐节点独立成组，不在其他分组重复展示。
                if ($isRecommendedRoot($cid)) continue;
                $children[] = ['id' => $cid, 'name' => (string)$rowMap[$cid]['name']];
            }
            $l1[] = [
                'id' => $id,
                'name' => (string)$r['name'],
                'is_recommend' => $withRecommend ? (isset($recommended[$id]) ? 1 : 0) : 0,
                'children' => $children,
                'child_ids' => [],
            ];
        }
        if ($withRecommend && $l1) {
            $ordered = [];
            foreach ([1, 0] as $flag) {
                foreach ($l1 as $item) if (intval($item['is_recommend']) === $flag) $ordered[] = $item;
            }
            $l1 = $ordered;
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
            if ($v['cover']) $v['cover'] = \app\common\PhotoThumb::url($v['cover']);// 列表封面用缩略图（移动端提速）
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
                    $v['cover'] = \app\common\PhotoThumb::url($latest[intval($v['id'])]);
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
     * 上架主题列表（免登录）：只统计当前仍可选的照片模板数量。
     */
    public function themes()
    {
        $list = Db::name('photo_theme')->where('aid', $this->aid)->where('status', '>', 0)
            ->field('id,name,description,cid,gid,fwid,cover,sharetitle,sharepic,sharedesc,base_price,included_count,extra_price,sales,sort,showtj,gettj,status,start_time,end_time,start_hours,end_hours,member_level_discount_status,scoredkmaxset,scoredkmaxval,media_type,select_mode')
            ->order('sort desc,id asc')->select()->toArray();
        $list = array_values(array_filter($list, function ($theme) { return $this->themeIsActive($theme) && $this->themeCanView($theme); }));
        $this->fillThemeTemplateCounts($list);
        $list = array_values(array_filter($list, function ($theme) {
            return $theme['template_count'] > 0;
        }));
        return $this->json(['status' => 1, 'data' => ['list' => $list]]);
    }

    /** 主题详情（免登录）：模板下架或不再满足照片约束时自动过滤。 */
    public function themeDetail()
    {
        $themeId = intval(input('post.id', input('param.id', 0)));
        if ($themeId <= 0) return $this->json(['status' => 0, 'msg' => '参数错误']);
        $theme = Db::name('photo_theme')->where('aid', $this->aid)->where('status', '>', 0)
            ->where('id', $themeId)->find();
        if (!$theme || !$this->themeIsActive($theme) || !$this->themeCanView($theme)) return $this->json(['status' => 0, 'msg' => '主题不存在或已下架']);
        $templates = $this->getThemeTemplates($theme);
        if (!$templates) return $this->json(['status' => 0, 'msg' => '主题暂无可选模板，请稍后再试']);
        // 单选模式（select_mode=1）：按模板价计费，附整体价格区间供 C 端展示「¥x 起」。
        if (intval(isset($theme['select_mode']) ? $theme['select_mode'] : 0) === 1) {
            $min = null; $max = null;
            foreach ($templates as $tpl) {
                $cents = $tpl['charge_mode'] === 'point' ? 0 : intval(round(floatval($tpl['price']) * 100));
                if ($min === null || $cents < $min) $min = $cents;
                if ($max === null || $cents > $max) $max = $cents;
            }
            $theme['price_min'] = $min / 100;
            $theme['price_max'] = $max / 100;
        }
        // 附加模板所属分类名（C 端单选模式分组标题与分类筛选直接使用；categories 树仅两级、不含二级分类）
        $cateIds = array_values(array_unique(array_filter(array_map('intval', array_column($templates, 'cate_id')))));
        $cateNameMap = $cateIds ? Db::name('photo_category')->where('aid', $this->aid)->where('id', 'in', $cateIds)->column('name', 'id') : [];
        foreach ($templates as &$tpl) {
            $tpl['id'] = intval($tpl['id']);
            $tpl['cover'] = !empty($tpl['cover']) ? \app\common\PhotoThumb::url($tpl['cover']) : '';// 主题详情风格列表封面用缩略图
            $tpl['cate_name'] = isset($cateNameMap[intval($tpl['cate_id'])]) ? $cateNameMap[intval($tpl['cate_id'])] : '';
            // 公安回执接口未对接（灰度开关 photo_idcard_receipt 未开）：enabled 置 0 禁下单，
            // available 置 0 供 C 端保留展示但置灰；数据层 params_map 不改动，对接后开关联调即恢复
            if (isset($tpl['params_map']) && strpos((string)$tpl['params_map'], 'receipt') !== false) {
                $pm = json_decode((string)$tpl['params_map'], true);
                if (is_array($pm) && isset($pm['receipt']) && !getcustom('photo_idcard_receipt')) {
                    $pm['receipt']['enabled'] = 0;
                    $pm['receipt']['available'] = 0;
                    $tpl['params_map'] = json_encode($pm, JSON_UNESCAPED_UNICODE);
                }
            }
        }
        unset($tpl);
        $themeCovers = [];
        foreach ($templates as $tpl) {
            if ($tpl['cover'] !== '' && !in_array($tpl['cover'], $themeCovers, true)) $themeCovers[] = $tpl['cover'];
        }
        $theme = $this->formatTheme($theme, count($templates), $themeCovers);
        $theme['templates'] = $templates;
        return $this->json(['status' => 1, 'data' => $theme]);
    }

    /**
     * 创作内容聚合搜索（免登录；后台「搜索框」组件勾选创作范围后的落地检索）
     * POST keyword 必填（超 30 字截断）；scope 逗号串 theme,tpl,app,wf（缺省四类全查）
     * 输出 data.sections 为有序分组（仅保留命中段），卡片统一字段 id/title/subtitle/cover/price/meta/link
     * 数据边界：本站三类全部按 aid + 启用态过滤，主题复用列表页的生效/可见性/有模板三重规则；
     *           工作流为引擎示例资产（与 workflows 同源），引擎不可达时该段返回空不影响其余结果
     */
    public function search()
    {
        $keyword = trim((string)input('post.keyword', input('param.keyword', '')));
        if ($keyword === '') return $this->json(['status' => 0, 'msg' => '请输入搜索关键词']);
        $keyword = mb_substr($keyword, 0, 30);
        $scope = [];
        foreach (explode(',', trim((string)input('post.scope', input('param.scope', '')))) as $s) {
            $s = trim($s);
            if (in_array($s, ['theme', 'tpl', 'app', 'wf'], true)) $scope[$s] = true;
        }
        if (!$scope) $scope = ['theme' => true, 'tpl' => true, 'app' => true, 'wf' => true];
        // LIKE 通配符转义，避免关键词里的 % _ 变成全量匹配
        $like = '%' . addcslashes($keyword, '%_\\') . '%';
        $sections = [];
        $map = [
            'theme' => [$this->searchThemes($like), '主题模板'],
            'tpl'   => [$this->searchTemplates($like), '照相馆模板'],
            'app'   => [$this->searchApps($like), '应用'],
            'wf'    => [$this->searchWorkflows($keyword), '工作流'],
        ];
        $total = 0;
        foreach (['theme', 'tpl', 'app', 'wf'] as $key) {
            if (!isset($scope[$key])) continue;
            $sec = $map[$key][0];
            $sec['name'] = $map[$key][1];
            if (intval($sec['count']) > 0) { $sections[] = $sec; $total += intval($sec['count']); }
        }
        return $this->json(['status' => 1, 'data' => [
            'keyword'  => $keyword,
            'total'    => $total,
            'sections' => array_values($sections),
        ]]);
    }

    /** 搜索段·主题模板：命中名称/说明，仅保留生效可见且有可选模板的主题（封面取首个模板缩略图） */
    private function searchThemes($like)
    {
        $rows = Db::name('photo_theme')->where('aid', $this->aid)->where('status', '>', 0)
            ->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)->whereOr('description', 'like', $like);
            })
            ->field('id,name,description,base_price,sales,status,start_time,end_time,start_hours,end_hours,showtj,member_level_discount_status,scoredkmaxset,scoredkmaxval,included_count,extra_price,select_mode')
            ->order('sort desc,id asc')->limit(40)->select()->toArray();
        $rows = array_values(array_filter($rows, function ($t) {
            return $this->themeIsActive($t) && $this->themeCanView($t);
        }));
        $this->fillThemeTemplateCounts($rows);
        $list = [];
        foreach ($rows as $t) {
            if (intval($t['template_count']) <= 0) continue;
            if (count($list) >= 20) break;
            $covers = !empty($t['theme_covers']) ? $t['theme_covers'] : [];
            $list[] = [
                'id'       => intval($t['id']),
                'title'    => (string)$t['name'],
                'subtitle' => mb_substr((string)$t['description'], 0, 40),
                'cover'    => $covers ? $covers[0] : '',
                'price'    => round(floatval($t['base_price']), 2),
                'meta'     => intval($t['template_count']) . ' 个风格',
                'link'     => '/h5/photo/theme.html?id=' . intval($t['id']),
            ];
        }
        return ['key' => 'theme', 'name' => '', 'count' => count($list), 'list' => $list];
    }

    /** 搜索段·照相馆模板：命中模板名，封面走缩略图（与 templates 接口同一移动端提速规则） */
    private function searchTemplates($like)
    {
        $rows = Db::name('photo_template')->where('aid', $this->aid)->where('status', 1)
            ->where('name', 'like', $like)
            ->field('id,name,cover,price,media_type,charge_mode,point_price,photo_count')
            ->order('sort desc,id asc')->limit(20)->select()->toArray();
        $list = [];
        foreach ($rows as $t) {
            $list[] = [
                'id'       => intval($t['id']),
                'title'    => (string)$t['name'],
                'subtitle' => $t['media_type'] === 'video' ? '视频模板' : '照片模板',
                'cover'    => $t['cover'] ? \app\common\PhotoThumb::url($t['cover']) : '',
                'price'    => $t['charge_mode'] === 'point' ? 0 : round(floatval($t['price']), 2),
                'meta'     => $t['charge_mode'] === 'point' ? intval($t['point_price']) . ' 点' : '',
                'link'     => '/h5/photo/template.html?id=' . intval($t['id']),
            ];
        }
        return ['key' => 'tpl', 'name' => '', 'count' => count($list), 'list' => $list];
    }

    /** 搜索段·应用：命中名称/副标题/说明，落地到 uniapp 应用页（hash 路由，与「选择链接-应用」同口径） */
    private function searchApps($like)
    {
        $rows = Db::name('photo_app')->where('aid', $this->aid)->where('status', 1)->where('isdel', 0)
            ->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)->whereOr('subtitle', 'like', $like)->whereOr('description', 'like', $like);
            })
            ->field('id,name,code,subtitle,cover')->order('sort desc,id asc')->limit(10)->select()->toArray();
        $list = [];
        foreach ($rows as $a) {
            $code = trim((string)$a['code']);
            if (!preg_match('/^[A-Za-z0-9_-]{2,32}$/', $code)) continue; //脏 code 不生成路由
            $list[] = [
                'id'       => intval($a['id']),
                'title'    => (string)$a['name'],
                'subtitle' => mb_substr((string)$a['subtitle'], 0, 40),
                'cover'    => $a['cover'] ? \app\common\PhotoThumb::url($a['cover']) : '',
                'price'    => 0,
                'meta'     => '应用',
                'link'     => '/h5/index.html#/pagesM/photo/' . $code,
            ];
        }
        return ['key' => 'app', 'name' => '', 'count' => count($list), 'list' => $list];
    }

    /** 搜索段·工作流：与官网 workflows 同源（引擎示例资产），命中名称/说明/标签
     *  落地说明：示例工作流的 id 是包内文件名（如 "50 Ad Variants Overnight.json"），
     *  不是画布 id，直接给 photo_auth/otCanvas 会被它的 32 位 hex 校验拦回首页；
     *  因此与官网 index3 同处理：下发 is_example/package/file，由前端点击时走
     *  ApiPhoto/importExample 克隆为「我的画布」后再跳 canvas_url；仅当 id 本身是合法
     *  画布 id（用户自有工作流）时才给出直达 link。
     */
    private function searchWorkflows($keyword)
    {
        $r = NodeToolClient::listExamples($this->aid);
        if (empty($r['status'])) return ['key' => 'wf', 'name' => '', 'count' => 0, 'list' => []];
        $rows = isset($r['data']) && is_array($r['data']) ? $r['data'] : [];
        $list = [];
        foreach ($rows as $w) {
            if (!is_array($w) || count($list) >= 10) continue;
            $id = trim((string)($w['id'] ?? ''));
            if ($id === '' || strlen($id) > 200) continue; //脏数据不给落地参数
            $name = trim((string)($w['name'] ?? ''));
            $desc = trim((string)($w['description'] ?? ''));
            $tags = is_array($w['tags'] ?? null) ? implode(' ', array_map('strval', $w['tags'])) : '';
            $haystack = $name . ' ' . $desc . ' ' . $tags;
            if (mb_stripos($haystack, $keyword) === false
                && stripos($id, $keyword) === false) continue;
            $thumb = (string)($w['thumbnail_url'] ?? '');
            $isExample = preg_match('/^[a-f0-9]{32}$/i', $id) ? 0 : 1;
            $list[] = [
                'id'        => $id,
                'title'     => $name !== '' ? $name : '未命名工作流',
                'subtitle'  => mb_substr($desc, 0, 40),
                'cover'     => $thumb !== '' ? '/index.php?s=/ApiPhoto/wfThumb&aid=' . $this->aid . '&u=' . rawurlencode($thumb) : '',
                'price'     => 0,
                'meta'      => '工作流 · ' . (isset($w['graph']['nodes']) && is_array($w['graph']['nodes']) ? count($w['graph']['nodes']) : 0) . ' 节点',
                'link'      => $isExample ? '' : '/index.php?s=/photo_auth/otCanvas&aid=' . $this->aid . '&id=' . rawurlencode($id),
                'is_example' => $isExample,
                'package'   => (string)($w['package_name'] ?? ''),
                'file'      => $isExample ? $id : '',
            ];
        }
        return ['key' => 'wf', 'name' => '', 'count' => count($list), 'list' => $list];
    }

    /**
     * 创建主题订单：一张人像生成多个模板，共用主题批次与支付单。
     * POST id,template_ids,photo,privacy_version
     */
    public function createThemeOrder()
    {
        $this->requireLogin();
        $themeId = intval(input('post.id', 0));
        $photo = trim((string)input('post.photo', ''));
        $privacyVersion = trim((string)input('post.privacy_version', ''));
        if ($themeId <= 0 || $photo === '') return $this->json(['status' => 0, 'msg' => '参数错误，请选择主题并上传照片']);
        // 与现有下单一致：隐私版本非空必传；配置了版本时必须以最新版本为准。
        $engine = NodeToolClient::getConfig($this->aid);
        $currentPrivacy = is_array($engine) && !empty($engine['privacy_version']) ? (string)$engine['privacy_version'] : '';
        if ($privacyVersion === '' || ($currentPrivacy !== '' && $privacyVersion !== $currentPrivacy)) {
            return $this->json(['status' => 0, 'msg' => '请先阅读并同意最新版隐私协议']);
        }
        $theme = Db::name('photo_theme')->where('aid', $this->aid)->where('status', '>', 0)->where('id', $themeId)->find();
        if (!$theme || !$this->themeIsActive($theme) || !$this->themeCanView($theme)) return $this->json(['status' => 0, 'msg' => '主题不存在或已下架']);
        if (!$this->themeCanBuy($theme)) return $this->json(['status' => 0, 'msg' => '当前会员不满足该主题的购买条件']);

        $templateIds = [];
        $rawIds = input('post.template_ids/a', []);
        if (!is_array($rawIds) && is_string($rawIds)) $rawIds = explode(',', $rawIds);
        foreach ((is_array($rawIds) ? $rawIds : []) as $rawId) {
            foreach (explode(',', (string)$rawId) as $tid) {
                $tid = intval(trim($tid));
                if ($tid > 0 && !in_array($tid, $templateIds, true)) $templateIds[] = $tid;
            }
        }
        if (!$templateIds) return $this->json(['status' => 0, 'msg' => '请至少选择一个模板']);
        if (count($templateIds) > 50) return $this->json(['status' => 0, 'msg' => '一个主题一次最多选择50个模板']);

        // 所选模板必须全部属于当前租户/商户主题，且仍上架、为单照片照片模板。
        $available = $this->getThemeTemplates($theme);
        $tplMap = [];
        foreach ($available as $tpl) $tplMap[intval($tpl['id'])] = $tpl;
        $selected = [];
        foreach ($templateIds as $tid) {
            if (!isset($tplMap[$tid])) {
                return $this->json(['status' => 0, 'msg' => '所选模板不属于该主题或已下架，请刷新后重选']);
            }
            $selected[] = $tplMap[$tid];
        }
        // 签名 URL 归一化为私有相对路径，避免签名过期影响生成与对账。
        if (strpos($photo, '/index.php?s=/ApiPhotoWebhook/photoUrl') !== false) {
            $query = [];
            parse_str((string)parse_url(html_entity_decode($photo, ENT_QUOTES, 'UTF-8'), PHP_URL_QUERY), $query);
            $photo = isset($query['p']) ? trim((string)$query['p']) : '';
        }
        $photo = preg_replace('#^https?://[^/]+/#i', '', $photo);
        $photo = ltrim(rawurldecode($photo), '/');
        if ($photo === '' || strpos($photo, '..') !== false) return $this->json(['status' => 0, 'msg' => '照片无效，请重新上传']);
        if (strpos($photo, 'upload/ot_private/') === 0 && strpos($photo, 'upload/ot_private/' . intval($this->mid) . '/') !== 0) {
            return $this->json(['status' => 0, 'msg' => '照片无效，请重新上传']);
        }
        if (!\app\common\Pic::tolocal($photo, $this->aid)) return $this->json(['status' => 0, 'msg' => '照片无效，请重新上传']);

        $count = count($selected);
        $baseCents = intval(round(floatval($theme['base_price']) * 100));
        $extraCents = intval(round(floatval($theme['extra_price']) * 100));
        $includedCount = max(0, intval($theme['included_count']));
        $originalCents = $baseCents + max(0, $count - $includedCount) * $extraCents;
        $pricing = $this->themePricing($theme, $originalCents, intval(input('post.usescore', 0)) === 1);
        $totalCents = $pricing['pay_cents'];
        $scoreCents = $pricing['score_cents'];
        $discountCents = $pricing['discount_cents'];
        if ($totalCents < 0 || $totalCents > 9999999999) return $this->json(['status' => 0, 'msg' => '主题价格配置异常，请联系客服']);
        $commissionBasisCents = intval($this->sysset['fxjiesuantype'] == 1 ? round($totalCents) : $originalCents);
        if (intval($this->sysset['fxjiesuantype']) == 2) $commissionBasisCents = $originalCents;
        $commissionRows = $this->themeCommissionRows($theme, $this->member, $commissionBasisCents / 100, $count);
        $commissionJson = json_encode($commissionRows);
        $orderPrices = $this->allocateThemePrices($baseCents, $extraCents, $includedCount, $count, $discountCents, $scoreCents);
        $batchId = 'T' . date('ymdHis') . bin2hex(random_bytes(9));
        $now = time();
        $orderIds = [];
        $orders = [];
        Db::startTrans();
        try {
            foreach ($selected as $i => $tpl) {
                $priceCents = $orderPrices[$i]['price'];
                $orderDiscount = $orderPrices[$i]['discount'];
                $orderScore = $orderPrices[$i]['score'];
                $orderScoreCost = $i === 0 ? $pricing['score_cost'] : 0;
                $ordernum = 'P' . date('ymdHis') . rand(10000, 99999);
                $orderId = Db::name('photo_order')->insertGetId([
                    'aid' => $this->aid,
                    'bid' => $tpl['bid'],
                    'mid' => $this->mid,
                    'ordernum' => $ordernum,
                    'template_id' => $tpl['id'],
                    'template_name' => $tpl['name'],
                    'workflow_id' => $tpl['workflow_id'],
                    'params' => (string)$tpl['params_map'],
                    'source_image' => $photo,
                    'price' => number_format($priceCents / 100, 2, '.', ''),
                    'discount_money' => number_format($orderDiscount / 100, 2, '.', ''),
                    'scoredk_money' => number_format($orderScore / 100, 2, '.', ''),
                    'scoredkscore' => $orderScoreCost,
                    'commission_data' => $commissionJson,
                    'point_cost' => 0,
                    'status' => 0,
                    'media_type' => 'photo',
                    'theme_id' => $theme['id'],
                    'theme_name' => $theme['name'],
                    'theme_batch_id' => $batchId,
                    'privacy_version' => $privacyVersion,
                    'consent_time' => $now,
                    'createtime' => $now,
                ]);
                if (!$orderId) throw new \RuntimeException('create photo order failed');
                $orderIds[] = $orderId;
                $orders[] = ['orderid' => $orderId, 'ordernum' => $ordernum, 'template_id' => intval($tpl['id']), 'template_name' => $tpl['name']];
                if ($commissionRows) {
                    foreach ($commissionRows as $row) {
                        Db::name('member_commission_record')->insert([
                            'aid' => $this->aid, 'mid' => $row['mid'], 'frommid' => $this->mid,
                            'orderid' => $orderId, 'ogid' => $orderId, 'proid' => $themeId,
                            'type' => 'photo', 'level' => $row['level'], 'commission' => $row['commission'],
                            'score' => $row['score'], 'remark' => '下级购买主题奖励', 'createtime' => $now,
                        ]);
                    }
                }
            }
            $payorderid = 0;
            if ($totalCents > 0) {
                $payorderid = \app\model\Payorder::createorder(
                    $this->aid, $theme['bid'], $this->mid, 'photo',
                    $orderIds[0], $orders[0]['ordernum'], 'AI照相馆主题-' . $theme['name'], $totalCents / 100, $pricing['score_cost']
                );
                if ($payorderid <= 0) throw new \RuntimeException('create payorder failed');
                Db::name('photo_order')->where('aid', $this->aid)->where('mid', $this->mid)
                    ->where('theme_batch_id', $batchId)->update(['payorderid' => $payorderid]);
            } elseif ($pricing['score_cost'] > 0) {
                $rs = \app\common\Member::addscore($this->aid, $this->mid, -$pricing['score_cost'], '主题积分抵扣:' . $theme['name'], '', $theme['bid']);
                if (!is_array($rs) || $rs['status'] != 1) throw new \RuntimeException('deduct score failed');
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            writeLog('photo theme order failed err=' . $e->getMessage(), 'photo');
            return $this->json(['status' => 0, 'msg' => '订单创建失败，请稍后重试']);
        }
        // 免费主题在事务提交后再触发生成，避免异步进程读到未提交订单。
        if ($totalCents === 0) foreach ($orderIds as $orderId) self::markPaidAndTrigger($orderId);
        return $this->json(['status' => 1, 'msg' => '提交成功', 'data' => [
            'theme_batch_id' => $batchId,
            'theme_id' => intval($theme['id']),
            'theme_name' => $theme['name'],
            'orders' => $orders,
            'count' => $count,
            'orderid' => $orderIds[0],
            'money' => $totalCents / 100,
            'original_money' => $originalCents / 100,
            'discount_money' => $discountCents / 100,
            'scoredk_money' => $scoreCents / 100,
            'scoredkscore' => $pricing['score_cost'],
            'can_use_score' => $pricing['can_use_score'],
            'payorderid' => $payorderid,
        ]]);
    }

    /** 主题批次订单聚合（登录会员本人）；POST theme_batch_id */
    public function themeOrder()
    {
        $this->requireLogin();
        $batchId = trim((string)input('post.theme_batch_id', ''));
        if ($batchId === '' || !preg_match('/^T[0-9]{12}[a-f0-9]{18}$/', $batchId)) {
            return $this->json(['status' => 0, 'msg' => '参数错误']);
        }
        $orders = Db::name('photo_order')->where('aid', $this->aid)->where('mid', $this->mid)
            ->where('theme_batch_id', $batchId)->where('isdel', 0)->order('id asc')->select()->toArray();
        if (!$orders) return $this->json(['status' => 0, 'msg' => '主题订单不存在']);
        // 复用单订单状态查询的补偿逻辑，避免生成进程丢失后批次永久停在生成中。
        foreach ($orders as $order) {
            if ($order['status'] == 1 && $order['trigger_time'] > 0 && time() - $order['trigger_time'] > 60 && $order['retry_count'] < 2) {
                NodeToolClient::asyncTrigger($this->aid, $order['id']);
                Db::name('photo_order')->where('id', $order['id'])->inc('retry_count')->update();
            }
            if ($order['status'] == 2 && $order['trigger_time'] > 0 && time() - $order['trigger_time'] > 90) {
                $this->_recoverFromEngine($order);
            }
        }
        $orders = Db::name('photo_order')->where('aid', $this->aid)->where('mid', $this->mid)
            ->where('theme_batch_id', $batchId)->where('isdel', 0)->order('id asc')->select()->toArray();
        return $this->json(['status' => 1, 'data' => $this->formatThemeBatch($orders)]);
    }

    /** 主题下当前可选模板（服务端下单与详情共用的 fail-closed 校验）。
     *  字段含 price/charge_mode/point_price/cate_id：单选按模板价模式与分类分组依赖。 */
    private function getThemeTemplates($theme)
    {
        return Db::name('photo_template')->alias('t')
            ->join('photo_theme_template rel', 'rel.template_id=t.id')
            ->where('rel.aid', $this->aid)->where('rel.theme_id', $theme['id'])
            ->where('t.aid', $this->aid)->where('t.bid', $theme['bid'])
            ->where('t.status', 1)->where('t.media_type', 'photo')->where('t.photo_count', 'in', [1, 2])
            ->field('t.id,t.name,t.cover,t.media_type,t.workflow_id,t.params_map,t.photo_count,t.bid,t.sort,t.price,t.charge_mode,t.point_price,t.cate_id')
            ->order('t.sort desc,t.id asc')->select()->toArray();
    }

    /** 为主题列表补充可选模板数并格式化输出。 */
    private function fillThemeTemplateCounts(&$list)
    {
        $themeIds = array_map('intval', array_column($list, 'id'));
        $counts = [];
        if ($themeIds) {
            $rows = Db::name('photo_template')->alias('t')
                ->join('photo_theme_template rel', 'rel.template_id=t.id')
                ->join('photo_theme th', 'th.id=rel.theme_id')
                ->where('rel.aid', $this->aid)->where('rel.theme_id', 'in', $themeIds)
                ->where('th.aid', $this->aid)->where('t.aid', $this->aid)->whereRaw('t.bid=th.bid')->where('t.status', 1)
                ->where('t.media_type', 'photo')->where('t.photo_count', 'in', [1, 2])
                ->group('rel.theme_id')->column('COUNT(*)', 'rel.theme_id');
            $counts = $rows;
        }
        $salesCounts = [];
        if ($themeIds) {
            $rows = Db::name('photo_order')->where('aid', $this->aid)->where('theme_id', 'in', $themeIds)
                ->where('status', 'in', [1, 2, 3])->where('isdel', 0)
                ->group('theme_id')->column('COUNT(*)', 'theme_id');
            $salesCounts = $rows;
        }
        $coverMap = [];
        if ($themeIds) {
            $rows = Db::name('photo_template')->alias('t')
                ->join('photo_theme_template rel', 'rel.template_id=t.id')
                ->join('photo_theme th', 'th.id=rel.theme_id')
                ->where('rel.aid', $this->aid)->where('rel.theme_id', 'in', $themeIds)
                ->where('th.aid', $this->aid)->where('t.aid', $this->aid)->whereRaw('t.bid=th.bid')
                ->where('t.status', 1)->where('t.media_type', 'photo')->where('t.photo_count', 'in', [1, 2])
                ->where('t.cover', '<>', '')->field('rel.theme_id,t.cover')
                ->order('t.sort desc,t.id asc')->select()->toArray();
            foreach ($rows as $row) $coverMap[$row['theme_id']][] = $row['cover'];
        }
        foreach ($list as &$theme) {
            $themeId = intval($theme['id']);
            $covers = [];
            foreach (isset($coverMap[$themeId]) ? $coverMap[$themeId] : [] as $cover) {
                $url = \app\common\PhotoThumb::url($cover);// 主题列表轮播封面用缩略图
                if (!in_array($url, $covers, true)) $covers[] = $url;
            }
            $theme = $this->formatTheme($theme, isset($counts[$themeId]) ? intval($counts[$themeId]) : 0, $covers);
            $theme['sales'] = intval($theme['sales']) + intval(isset($salesCounts[$themeId]) ? $salesCounts[$themeId] : 0);
        }
        unset($theme);
    }

    /** 与商城一致：下架、定时、跨天周期上架统一在此判定 */
    private function themeIsActive($theme)
    {
        $status = intval($theme['status']);
        if ($status === 1) return true;
        if ($status === 2) return !empty($theme['start_time']) && !empty($theme['end_time']) && strtotime($theme['start_time']) <= time() && strtotime($theme['end_time']) >= time();
        if ($status === 3) {
            $start = (string)$theme['start_hours'];
            $end = (string)$theme['end_hours'];
            if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) return false;
            $now = date('H:i');
            return ($start < $end && $start <= $now && $now <= $end) || ($start >= $end && ($start <= $now || $now <= $end));
        }
        return false;
    }

    private function themeCanView($theme)
    {
        $ids = $this->themeConditionIds($theme, 'showtj');
        if (in_array(-1, $ids, true)) return true;
        if (empty($this->member)) return in_array(-2, $ids, true);
        return (intval($this->member['subscribe']) === 1 && in_array(0, $ids, true))
            || in_array(intval($this->member['levelid']), $ids, true);
    }

    private function themeCanBuy($theme)
    {
        $ids = $this->themeConditionIds($theme, 'gettj');
        if (in_array(-1, $ids, true)) return true;
        if (empty($this->member)) return false;
        return (intval($this->member['subscribe']) === 1 && in_array(0, $ids, true))
            || in_array(intval($this->member['levelid']), $ids, true);
    }

    private function themeConditionIds($theme, $field)
    {
        $value = isset($theme[$field]) && $theme[$field] !== '' ? (string)$theme[$field] : '-1';
        return array_map('intval', array_filter(explode(',', $value), function ($id) { return $id !== ''; }));
    }

    /** 会员折扣作用于基础价及超额费；积分在会员折扣后计算 */
    private function themePricing($theme, $originalCents, $useScore)
    {
        $discountCents = 0;
        $discount = 0;
        $allowDiscount = intval($theme['member_level_discount_status']) !== 0;
        if ($allowDiscount && intval($theme['member_level_discount_status']) === -1 && intval(getShopSet($this->aid, 'discount')) === 0) $allowDiscount = false;
        if ($allowDiscount && !empty($this->member)) {
            $level = Db::name('member_level')->where('aid', $this->aid)->where('id', $this->member['levelid'])->find();
            $discount = $level ? floatval($level['discount']) : 0;
            if ($discount > 0 && $discount < 10) $discountCents = intval(round($originalCents * (1 - $discount * 0.1)));
        }
        $afterDiscount = max(0, $originalCents - $discountCents);
        $scoreCents = 0;
        $scoreCost = 0;
        $canUseScore = false;
        $mode = intval($theme['scoredkmaxset']);
        $score2money = floatval($this->sysset['score2money']);
        if ($useScore && $mode !== -1 && $score2money > 0 && !empty($this->member)) {
            $limit = $afterDiscount;
            if ($mode === 1) $limit = intval(round($afterDiscount * floatval($theme['scoredkmaxval']) / 100));
            elseif ($mode === 2) $limit = intval(round(floatval($theme['scoredkmaxval']) * 100));
            else {
                $percent = floatval($this->sysset['scoredkmaxpercent']);
                $limit = $percent > 0 && $percent <= 100 ? intval(round($afterDiscount * $percent / 100)) : 0;
            }
            $available = intval(round(floatval($this->member['score']) * $score2money * 100));
            $limit = max(0, min($afterDiscount, $limit, $available));
            $precision = pow(10, intval($this->score_weishu));
            $balance = floor(floatval($this->member['score']) * $precision) / $precision;
            // 积分按最小单位向下取整，不能超过抵扣上限或会员余额。
            $costLimit = floor($limit / 100 / $score2money / $precision) * $precision;
            $scoreCost = dd_score_format(min($costLimit, $balance), $this->score_weishu);
            $scoreCents = intval(round($scoreCost * $score2money * 100));
            $canUseScore = $scoreCost > 0;
        }
        return ['discount_cents' => $discountCents, 'score_cents' => $scoreCents, 'score_cost' => $scoreCost,
            'pay_cents' => max(0, $afterDiscount - $scoreCents), 'can_use_score' => $canUseScore, 'discount' => $discount];
    }

    /** 原价按分拆分，优惠依次摊销，所有子订单实付之和严格等于支付单金额 */
    private function allocateThemePrices($baseCents, $extraCents, $includedCount, $count, $discountCents, $scoreCents)
    {
        $baseShare = intdiv($baseCents, $count);
        $baseRemainder = $baseCents % $count;
        $discountLeft = $discountCents;
        $scoreLeft = $scoreCents;
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $original = $baseShare + ($i === $count - 1 ? $baseRemainder : 0) + ($i >= $includedCount ? $extraCents : 0);
            $discount = min($original, $discountLeft);
            $discountLeft -= $discount;
            $score = min($original - $discount, $scoreLeft);
            $scoreLeft -= $score;
            $rows[] = ['price' => $original - $discount - $score, 'discount' => $discount, 'score' => $score];
        }
        return $rows;
    }

    /** 复用商城分销引擎；固定金额/积分按子订单计算，比例按子订单计价基数计算 */
    private function themeCommissionRows($theme, $member, $totalPrice, $count)
    {
        if (empty($member) || intval($theme['commissionset']) === -1) return [];
        $data = \app\common\Fenxiao::fenxiao($this->sysset, $member, $theme, 1, $totalPrice / $count);
        $rows = [];
        foreach ([1, 2] as $level) {
            $mid = intval(isset($data['parent' . $level]) ? $data['parent' . $level] : 0);
            $commission = round(floatval(isset($data['parent' . $level . 'commission']) ? $data['parent' . $level . 'commission'] : 0), 2);
            $score = intval(isset($data['parent' . $level . 'score']) ? $data['parent' . $level . 'score'] : 0);
            if ($mid > 0 && ($commission > 0 || $score > 0)) $rows[] = ['mid' => $mid, 'level' => $level, 'commission' => $commission, 'score' => $score];
        }
        return $rows;
    }

    private function formatTheme($theme, $templateCount, $themeCovers = [])
    {
        $theme['id'] = intval($theme['id']);
        $originalBase = floatval($theme['base_price']);
        $originalExtra = floatval($theme['extra_price']);
        $pricing = $this->themePricing($theme, intval(round($originalBase * 100)), false);
        $theme['original_base_price'] = $originalBase;
        $theme['original_extra_price'] = $originalExtra;
        $theme['base_price'] = round($originalBase - $pricing['discount_cents'] / 100, 2);
        $theme['extra_price'] = round($originalExtra * ($pricing['discount'] > 0 && $pricing['discount'] < 10 ? $pricing['discount'] / 10 : 1), 4);
        $theme['member_discount'] = $pricing['discount'];
        $theme['can_buy'] = $this->themeCanBuy($theme);
        $theme['member_level_discount_status'] = intval($theme['member_level_discount_status']);
        $theme['scoredkmaxset'] = intval($theme['scoredkmaxset']);
        $theme['scoredkmaxval'] = floatval($theme['scoredkmaxval']);
        $theme['score_balance'] = !empty($this->member) ? floatval($this->member['score']) : 0;
        $theme['score2money'] = floatval($this->sysset['score2money']);
        $theme['score_weishu'] = intval($this->score_weishu);
        $theme['score_limit_percent'] = intval($theme['scoredkmaxset']) === 0 ? floatval($this->sysset['scoredkmaxpercent']) : 0;
        $theme['included_count'] = intval($theme['included_count']);
        // select_mode：0=多选批量(主题价) 1=单选(按所选模板 price/charge_mode 走 createOrder)
        $theme['select_mode'] = intval(isset($theme['select_mode']) ? $theme['select_mode'] : 0);
        $theme['template_count'] = $templateCount;
        $theme['theme_covers'] = $themeCovers;
        $theme['cover'] = $themeCovers ? $themeCovers[0] : '';
        $theme['sharetitle'] = !empty($theme['sharetitle']) ? $theme['sharetitle'] : $theme['name'];
        $theme['sharedesc'] = !empty($theme['sharedesc']) ? $theme['sharedesc'] : $theme['description'];
        $theme['sharepic'] = !empty($theme['sharepic'])
            ? (preg_match('#^https?://#i', $theme['sharepic']) ? $theme['sharepic'] : PRE_URL . '/' . ltrim($theme['sharepic'], '/'))
            : $theme['cover'];
        return $theme;
    }

    /** 批次聚合：保留每笔订单状态/退款状态/成品，供 H5 独立展示与重试查看。 */
    private function formatThemeBatch($orders)
    {
        $statusMap = [0 => '待支付', 1 => '排队中', 2 => '生成中', 3 => '生成完成', 4 => '生成失败', 5 => '已退款'];
        $total = 0;
        $completed = 0;
        $failed = 0;
        $pending = 0;
        $list = [];
        foreach ($orders as $order) {
            $status = intval($order['status']);
            $total += intval(round(floatval($order['price']) * 100));
            if ($status === 3) $completed++;
            elseif (in_array($status, [4, 5], true)) $failed++;
            else $pending++;
            $output = $order['output_image'] ? PRE_URL . '/' . ltrim($order['output_image'], '/') : '';
            $list[] = [
                'id' => intval($order['id']),
                'template_id' => intval($order['template_id']),
                'template_name' => $order['template_name'],
                'status' => $status,
                'status_text' => isset($statusMap[$status]) ? $statusMap[$status] : '未知',
                'price' => floatval($order['price']),
                'error_msg' => (string)$order['error_msg'],
                'refund_status' => intval($order['refund_status']),
                'refund_text' => intval($order['refund_status']) === 1 ? '已退款' : (intval($order['refund_status']) === 2 ? '退款失败，请联系客服' : ''),
                'output_url' => $output,
                'detail_url' => 'detail.html?id=' . intval($order['id']),
                'finish_time' => intval($order['finish_time']),
            ];
        }
        $count = count($orders);
        if ($pending === $count && $orders[0]['status'] == 0) {
            $aggregateStatus = 'pending';
            $aggregateText = '待支付';
        } elseif ($completed === $count) {
            $aggregateStatus = 'completed';
            $aggregateText = '全部完成';
        } elseif ($completed > 0 && $failed > 0) {
            $aggregateStatus = 'partial_failed';
            $aggregateText = '部分完成 · 部分失败';
        } elseif ($completed > 0) {
            $aggregateStatus = 'partial_completed';
            $aggregateText = '部分完成';
        } elseif ($failed === $count) {
            $aggregateStatus = 'failed';
            $aggregateText = '全部失败';
        } else {
            $aggregateStatus = 'processing';
            $aggregateText = '生成中';
        }
        $first = $orders[0];
        return [
            'theme_batch_id' => $first['theme_batch_id'],
            'theme_id' => intval($first['theme_id']),
            'theme_name' => $first['theme_name'],
            'payorderid' => intval($first['payorderid']),
            'total_price' => $total / 100,
            'count' => $count,
            'completed_count' => $completed,
            'failed_count' => $failed,
            'pending_count' => $pending,
            'aggregate_status' => $aggregateStatus,
            'aggregate_text' => $aggregateText,
            'createtime' => intval($first['createtime']),
            'list' => $list,
        ];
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
                $tok = NodeToolClient::engineToken($this->aid, NodeToolClient::currentBid());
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
        // file 模式：{engine_user}/{name.ext}（bridge 重写 storage 直链）——按属主引擎账号解析 token（跨商户可服务）
        $file = trim((string)input('param.file', ''));
        $candidates = [];
        $eu = null;
        if ($file !== '') {
            if (!preg_match('#^[A-Za-z0-9._-]{3,64}/[A-Za-z0-9._-]{3,128}$#', $file) || strpos($file, '..') !== false) return response('', 404);
            $owner = explode('/', $file)[0];
            $eu = Db::name('photo_engine_user')->where('aid', $this->aid)->where('engine_user_id', $owner)->find();
            if (!$eu) return response('', 403);
            $candidates[] = $file;
        } else {
            $id = trim((string)input('param.id', ''));
            if (!preg_match('/^[a-f0-9]{32}$/', $id)) return response('', 404);
            // id 模式：当前商户上下文引擎账号（资产页/模型作品同上下文）
            $eu = Db::name('photo_engine_user')->where('aid', $this->aid)->where('bid', NodeToolClient::currentBid())->find();
            if (!$eu) $eu = Db::name('photo_engine_user')->where('aid', $this->aid)->where('bid', 0)->find();
            if (!$eu) return response('', 404);
            foreach (['png', 'jpg', 'jpeg', 'webp', 'mp4', 'mp3', 'wav'] as $ext) $candidates[] = $eu['engine_user_id'] . '/' . $id . '.' . $ext;
        }
        $tok = NodeToolClient::engineToken($this->aid, intval($eu['bid']));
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
        $tok = NodeToolClient::engineToken($this->aid, NodeToolClient::currentBid());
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
        $tok = NodeToolClient::engineToken($this->aid, NodeToolClient::currentBid());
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
        $bid = NodeToolClient::currentBid();
        $set = $bid > 0 ? Db::name('ai_set')->where('aid', $this->aid)->where('bid', $bid)->find() : null;
        if (!$set) $set = Db::name('ai_set')->where('aid', $this->aid)->where('bid', 0)->find();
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
        $tok = NodeToolClient::engineToken($this->aid, NodeToolClient::currentBid());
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
        $tok = NodeToolClient::engineToken($this->aid, NodeToolClient::currentBid());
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
        // 计费配置（商户优先，回退平台 bid=0）
        $bid = NodeToolClient::currentBid();
        $set = $bid > 0 ? Db::name('ai_set')->where('aid', $this->aid)->where('bid', $bid)->find() : null;
        if (!$set) $set = Db::name('ai_set')->where('aid', $this->aid)->where('bid', 0)->find();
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
        // 主题内单选下单（select_mode=1 主题走本链路）：theme_id 仅作归因，可选；
        // 传入则校验主题有效且所选模板均属于该主题，订单落 theme_id/theme_name。
        $themeId = intval(input('post.theme_id', 0));
        $themeRow = null;
        if ($themeId > 0) {
            $themeRow = Db::name('photo_theme')->where('aid', $this->aid)->where('status', '>', 0)
                ->where('id', $themeId)->find();
            if (!$themeRow || !$this->themeIsActive($themeRow)) {
                return $this->json(['status' => 0, 'msg' => '主题不存在或已下架']);
            }
            $relIds = Db::name('photo_theme_template')->where('aid', $this->aid)
                ->where('theme_id', $themeId)->where('template_id', 'in', $templateIds)->column('template_id');
            if (count(array_diff($templateIds, array_map('intval', $relIds))) > 0) {
                return $this->json(['status' => 0, 'msg' => '所选模板不属于该主题或已下架，请刷新后重选']);
            }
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
        // 回执单选择（带回执单模板如身份证照）：仅单模板金额付费单可选；服务端计价，不信任前端金额
        $receiptFee = 0.0; $receiptMethod = ''; $receiptContact = '';
        if (intval(input('post.receipt', 0)) === 1) {
            if (!getcustom('photo_idcard_receipt')) {
                return $this->json(['status' => 0, 'msg' => '回执单服务尚未开通（公安回执接口未对接）']);
            }
            if (count($templateIds) !== 1) {
                return $this->json(['status' => 0, 'msg' => '回执单仅支持单模板下单，请单独提交']);
            }
            $rTpl = $tplMap[$templateIds[0]];
            $rMap = json_decode((string)$rTpl['params_map'], true);
            $rcpt = is_array($rMap) && isset($rMap['receipt']) ? (array)$rMap['receipt'] : [];
            if (empty($rcpt['enabled'])) {
                return $this->json(['status' => 0, 'msg' => '所选模板不支持回执单']);
            }
            if (isset($rTpl['charge_mode']) && $rTpl['charge_mode'] === 'point') {
                return $this->json(['status' => 0, 'msg' => '点数订单暂不支持回执单']);
            }
            if (floatval($rTpl['price']) <= 0) {
                return $this->json(['status' => 0, 'msg' => '免费模板不支持回执单']);
            }
            $receiptMethod = trim((string)input('post.receipt_method', ''));
            $receiptContact = mb_substr(trim((string)input('post.receipt_contact', '')), 0, 250);
            if ($receiptMethod === 'email') {
                if (!filter_var($receiptContact, FILTER_VALIDATE_EMAIL)) {
                    return $this->json(['status' => 0, 'msg' => '请填写正确的电子邮箱地址']);
                }
            } elseif ($receiptMethod === 'post') {
                if (mb_strlen($receiptContact) < 5) {
                    return $this->json(['status' => 0, 'msg' => '请填写完整的邮寄收件地址']);
                }
            } else {
                return $this->json(['status' => 0, 'msg' => '请选择回执单收件方式']);
            }
            $receiptFee = floatval(isset($rcpt['receipt_price']) ? $rcpt['receipt_price'] : 15.00);
            if ($receiptFee < 0) $receiptFee = 0.0;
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

        // ===== 引擎可用性 fail-fast（2026-12-07）：不可用则不建单、不扣款 =====
        // 背景：2026-12-02 引擎侧点数耗尽导致 14 单"先收款后失败自动退款"，用户侧体验极差。
        // 这里在下单前做一次健康探测（60s 熔断缓存），把故障挡在收费动作之前。
        $health = NodeToolClient::engineHealth($this->aid);
        if (empty($health['ok'])) {
            return $this->json([
                'status' => 0,
                'code'   => 'engine_busy',
                'reason' => isset($health['reason']) ? $health['reason'] : 'unreachable',
                'msg'    => !empty($health['msg']) ? $health['msg'] : 'AI 生成服务正在维护，请稍后再试（本次未扣费）',
            ]);
        }

        // ===== 优惠券预校验（2026-12-07）：建单前完成全部校验，避免校验失败留下待支付脏单 =====
        $couponRecordId = intval(input('post.coupon_record_id', 0));
        $couponMoney = 0.0;
        if ($couponRecordId > 0) {
            if (count($templateIds) !== 1) {
                return $this->json(['status' => 0, 'msg' => '优惠券仅支持单个模板下单使用']);
            }
            $onlyTpl = $tplMap[intval($templateIds[0])];
            $onlyMode = (isset($onlyTpl['charge_mode']) && $onlyTpl['charge_mode'] === 'point') ? 'point' : 'money';
            if ($onlyMode !== 'money' || floatval($onlyTpl['price']) <= 0) {
                return $this->json(['status' => 0, 'msg' => '该模板不支持使用优惠券']);
            }
            $couponRec = Db::name('photo_coupon_record')->where('aid', $this->aid)->where('mid', $this->mid)
                ->where('id', $couponRecordId)->find();
            if (!$couponRec || intval($couponRec['status']) !== 0) {
                return $this->json(['status' => 0, 'msg' => '优惠券不存在或已使用']);
            }
            $nowTs = time();
            if (intval($couponRec['starttime']) > $nowTs || intval($couponRec['endtime']) < $nowTs) {
                return $this->json(['status' => 0, 'msg' => '优惠券已过期或未生效']);
            }
            // 抵扣基数 = 模板价（不含回执/邮寄等附加费），券不抵附加费
            $chkPre = $this->_photoCouponDiscount($couponRec, intval($onlyTpl['id']), floatval($onlyTpl['price']));
            if (!$chkPre['ok']) {
                return $this->json(['status' => 0, 'msg' => $chkPre['msg'] !== '' ? $chkPre['msg'] : '优惠券不可用']);
            }
            $couponMoney = $chkPre['money'];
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
            if ($themeRow) {
                $order['theme_id'] = intval($themeRow['id']);
                $order['theme_name'] = $themeRow['name'];
            }
            // 回执单：费用并入本单 price（随模板一起支付），预置待提交状态与收件信息
            if ($receiptFee > 0 && $chargeMode !== 'point' && floatval($tpl['price']) > 0) {
                $order['price'] = floatval($order['price']) + $receiptFee;
                $order['receipt_fee'] = $receiptFee;
                $order['receipt_method'] = $receiptMethod;
                $order['receipt_contact'] = $receiptContact;
                $order['receipt_status'] = 1; // 待提交（回执申报队列）
            }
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
            $row['price'] = floatval($tpl['price']) + $receiptFee;
            if ($receiptFee > 0) $row['receipt_fee'] = $receiptFee;
            $orders[] = $row;
            $moneyList[] = $row;
            $moneyTotal += floatval($tpl['price']) + $receiptFee;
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
        // ===== 优惠券核销（2026-12-07）：校验已在建单前完成，这里只做乐观锁核销与改价 =====
        if ($couponRecordId > 0 && $couponMoney > 0 && count($moneyList) === 1) {
            $mRow = $moneyList[0];
            // 乐观锁核销：仅 status=0 可核销，防并发重复使用同券
            $used = Db::name('photo_coupon_record')->where('id', $couponRecordId)->where('status', 0)
                ->update(['status' => 1, 'orderid' => intval($mRow['orderid']), 'usetime' => time()]);
            if (!$used) {
                // 并发抢用失败：删除刚建的本单（尚无支付单，直接清理，不留脏单）
                Db::name('photo_order')->where('id', intval($mRow['orderid']))->delete();
                return $this->json(['status' => 0, 'msg' => '优惠券已被使用，请刷新后重试']);
            }
            $newPrice = round(max(0, floatval($mRow['price']) - $couponMoney), 2);
            Db::name('photo_order')->where('id', intval($mRow['orderid']))->update([
                'price' => $newPrice, 'coupon_record_id' => $couponRecordId, 'coupon_money' => $couponMoney,
            ]);
            $moneyTotal = round(max(0, $moneyTotal - $couponMoney), 2);
            foreach ($orders as &$cRow) {
                if (intval($cRow['orderid']) === intval($mRow['orderid'])) {
                    $cRow['price'] = $newPrice;
                    $cRow['coupon_money'] = $couponMoney;
                }
            }
            unset($cRow);

            // 券后 0 元：直接进入待生成，不再生成支付单
            if ($newPrice <= 0) {
                self::markPaidAndTrigger(intval($mRow['orderid']));
                $moneyList = [];
                $moneyTotal = 0.0;
                foreach ($orders as &$fRow) {
                    if (intval($fRow['orderid']) === intval($mRow['orderid'])) $fRow['free'] = 1;
                }
                unset($fRow);
            }
        }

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
     * 照相馆可用优惠券列表（2026-12-07）
     * POST template_id（或 template_ids 数组的首个）
     * 仅返回：本人持有、未使用、在有效期内、适用该模板、满足门槛的券，并给出本单可抵扣金额
     */
    public function couponList()
    {
        $this->requireLogin();
        $templateId = intval(input('param.template_id', 0));
        if ($templateId <= 0) {
            $idsRaw = input('param.template_ids/a', []);
            foreach ((array)$idsRaw as $v) {
                $v = intval($v);
                if ($v > 0) { $templateId = $v; break; }
            }
        }
        if ($templateId <= 0) return $this->json(['status' => 0, 'msg' => '参数错误']);

        $tpl = Db::name('photo_template')->where('aid', $this->aid)->where('id', $templateId)->find();
        if (!$tpl) return $this->json(['status' => 0, 'msg' => '模板不存在']);

        // 免费模板/点数模板不参与券抵扣
        $price = floatval($tpl['price']);
        if ($price <= 0 || (isset($tpl['charge_mode']) && $tpl['charge_mode'] === 'point')) {
            return $this->json(['status' => 1, 'data' => ['list' => [], 'count' => 0]]);
        }

        $now = time();
        $rows = Db::name('photo_coupon_record')->where('aid', $this->aid)->where('mid', $this->mid)
            ->where('status', 0)->where('starttime', '<=', $now)->where('endtime', '>=', $now)
            ->order('money desc,id desc')->select()->toArray();

        $list = [];
        foreach ($rows as $r) {
            $chk = $this->_photoCouponDiscount($r, $templateId, $price);
            if (!$chk['ok']) continue;
            $list[] = [
                'id'         => intval($r['id']),
                'name'       => (string)$r['couponname'],
                'type'       => intval($r['type']),
                'money'      => floatval($r['money']),
                'discount'   => floatval($r['discount']),
                'minprice'   => floatval($r['minprice']),
                'endtime'    => intval($r['endtime']),
                'enddate'    => date('Y-m-d', intval($r['endtime'])),
                'deduct'     => $chk['money'],
                'deduct_txt' => '¥' . number_format($chk['money'], 2, '.', ''),
            ];
        }
        return $this->json(['status' => 1, 'data' => ['list' => $list, 'count' => count($list)]]);
    }

    /**
     * 计算一张券对某模板某金额的可抵扣额（纯计算，不写库）
     * @return array ['ok'=>bool,'money'=>float,'msg'=>string]
     */
    private function _photoCouponDiscount($rec, $templateId, $price)
    {
        $price = floatval($price);
        if ($price <= 0) return ['ok' => false, 'money' => 0.0, 'msg' => '该模板无需支付'];

        $minp = floatval(isset($rec['minprice']) ? $rec['minprice'] : 0);
        if ($minp > 0 && $price + 0.0001 < $minp) {
            return ['ok' => false, 'money' => 0.0, 'msg' => '未满' . $minp . '元不可用'];
        }
        // 适用模板：空=全部
        $tplIds = trim((string)(isset($rec['tpl_ids']) ? $rec['tpl_ids'] : ''));
        if ($tplIds !== '') {
            $allow = array_map('intval', array_filter(explode(',', $tplIds), function ($v) { return trim($v) !== ''; }));
            if (!in_array(intval($templateId), $allow, true)) {
                return ['ok' => false, 'money' => 0.0, 'msg' => '不适用于该模板'];
            }
        }

        $type = intval(isset($rec['type']) ? $rec['type'] : 1);
        if ($type === 2) { // 折扣券：discount 存 0.80 表示 8 折
            $disc = floatval(isset($rec['discount']) ? $rec['discount'] : 0);
            if ($disc <= 0 || $disc >= 1) return ['ok' => false, 'money' => 0.0, 'msg' => '折扣配置异常'];
            $money = round($price * (1 - $disc), 2);
            $cap = floatval(isset($rec['maxprice']) ? $rec['maxprice'] : 0);
            if ($cap > 0 && $money > $cap) $money = $cap;
        } else {           // 代金券
            $money = floatval(isset($rec['money']) ? $rec['money'] : 0);
        }
        if ($money <= 0) return ['ok' => false, 'money' => 0.0, 'msg' => '券金额异常'];
        if ($money > $price) $money = $price;
        return ['ok' => true, 'money' => round($money, 2), 'msg' => ''];
    }

    /**
     * 再来一单：返回按历史订单模板重新下单的跳转信息（2026-12-07）
     * POST orderid
     * 口径说明：生成失败/退款的订单已由系统自动退款，故不提供"免费重试"，
     *           改为引导同一模板重新下单，避免引擎故障期间被反复免费重跑造成资损。
     */
    public function reorder()
    {
        $this->requireLogin();
        $orderId = intval(input('post.orderid', 0));
        $order = $this->_getMyOrder($orderId);
        if (!$order) return $this->json(['status' => 0, 'msg' => '订单不存在']);

        $tplId = intval($order['template_id']);
        $tpl = Db::name('photo_template')->where('aid', $this->aid)->where('id', $tplId)->find();
        if (!$tpl || intval($tpl['status']) !== 1) {
            return $this->json(['status' => 0, 'msg' => '该模板已下架，可去创作页选择其他模板']);
        }
        $themeId = intval(isset($order['theme_id']) ? $order['theme_id'] : 0);
        if ($themeId > 0) {
            $theme = Db::name('photo_theme')->where('aid', $this->aid)
                ->where('id', $themeId)->where('status', '>', 0)->find();
            if (!$theme) $themeId = 0;
        }
        $jump = $themeId > 0
            ? 'theme.html?id=' . $themeId . '&template=' . $tplId
            : 'template.html?id=' . $tplId;

        return $this->json(['status' => 1, 'data' => [
            'template_id'   => $tplId,
            'template_name' => $tpl['name'],
            'theme_id'      => $themeId,
            'price'         => floatval($tpl['price']),
            'charge_mode'   => isset($tpl['charge_mode']) ? $tpl['charge_mode'] : 'money',
            'point_price'   => intval(isset($tpl['point_price']) ? $tpl['point_price'] : 0),
            'media_type'    => $tpl['media_type'] === 'video' ? 'video' : 'photo',
            'jump'          => $jump,
        ]]);
    }

    /**
     * 我的生成记录（作品列表）
     * POST page
     */
    public function orders()
    {
        $this->requireLogin();
        $page = max(1, intval(input('post.page', 1)));
        $pageSize = 20;
        $where = [
            ['aid', '=', $this->aid],
            ['mid', '=', $this->mid],
            ['isdel', '=', 0],
        ];
        $total = Db::name('photo_order')->where($where)->count();
        $list = Db::name('photo_order')
            ->where($where)
            ->field('id,ordernum,template_name,template_id,theme_id,theme_name,theme_batch_id,price,status,payorderid,output_image,output_video,media_type,error_msg,createtime,finish_time')
            ->order('id desc')
            ->page($page, $pageSize)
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
        return $this->json(['status' => 1, 'data' => [
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'hasmore' => $page * $pageSize < $total,
        ]]);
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
        //排队中(1)/生成中(2)均需保护：任务可能已被调度，删除会产生无人认领的生成任务与残留文件
        if (in_array(intval($order['status']), [1, 2], true)) return $this->json(['status' => 0, 'msg' => '排队中或生成中的订单请稍后再删除']);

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
            self::completePhotoRefund($orderId);
        } elseif (intval($order['refund_status']) == 0 && !empty($order['theme_id']) && floatval($order['price']) > 0 && intval($order['payorderid']) > 0) {
            // 主题订单恢复失败同样按本单分摊金额退款，不能重复退整单金额。
            $payorder = Db::name('payorder')->where('aid', $order['aid'])->where('id', $order['payorderid'])->find();
            if ($payorder && $payorder['status'] == 1) {
                $rs = \app\common\Wxpay::refund(
                    $order['aid'], $payorder['platform'], $payorder['ordernum'],
                    $payorder['money'], $order['price'], 'AI照片生成失败自动退款', $order['bid'], $payorder
                );
                if (is_array($rs) && $rs['status'] == 1) {
                    if (!self::completePhotoRefund($orderId)) {
                        Db::name('photo_order')->where('id', $orderId)->where('refund_status', 0)->update(['refund_status' => 2]);
                    }
                } else {
                    Db::name('photo_order')->where('id', $orderId)->where('refund_status', 0)->update([
                        'refund_status' => 2,
                        'error_msg' => $msg . '；退款失败:' . mb_substr(is_array($rs) ? (string)$rs['msg'] : 'unknown', 0, 200),
                    ]);
                }
            }
        }
        writeLog('photo order fail-refund id=' . $orderId . ' msg=' . $msg, 'photo');
    }

    // ================== 内部方法 ==================

    /**
     * 标记已支付并异步触发生成（幂等：仅 status=0 时推进）
     */
    public static function markPaidAndTrigger($orderId)
    {
        $order = Db::name('photo_order')->where('id', $orderId)->where('status', 0)->find();
        if (!$order) return false;
        $updated = Db::name('photo_order')->where('id', $orderId)->where('status', 0)->update([
            'status' => 1, 'trigger_time' => time(),
        ]);
        if (!$updated) return false;
        if (!empty($order['theme_id'])) {
            $set = getAdminSet($order['aid']);
            if (intval($set['fxjiesuantime']) === 1 && floatval($set['fxjiesuantime_delaydays']) <= 0) {
                \app\common\Order::giveCommission($order, 'photo');
            }
        }
        NodeToolClient::asyncTrigger($order['aid'], $orderId);
        return true;
    }

    /** 退款成功后返还主题抵扣积分并关闭/追回分销记录；事务保证并发退款只处理一次 */
    public static function completePhotoRefund($orderId)
    {
        Db::startTrans();
        try {
            $order = Db::name('photo_order')->where('id', intval($orderId))->lock(true)->find();
            if (!$order || intval($order['refund_status']) !== 0) {
                Db::commit();
                return false;
            }
            if (intval($order['scoredkscore']) > 0) {
                $rs = \app\common\Member::addscore($order['aid'], $order['mid'], intval($order['scoredkscore']), '主题订单退款返还积分', 'photo', $order['bid']);
                if (!is_array($rs) || $rs['status'] != 1) throw new \RuntimeException('refund score failed');
            }
            // 优惠券回滚：订单退款则把券退回未使用状态（2026-12-07）
            if (intval(isset($order['coupon_record_id']) ? $order['coupon_record_id'] : 0) > 0) {
                Db::name('photo_coupon_record')->where('id', intval($order['coupon_record_id']))
                    ->where('status', 1)->update(['status' => 0, 'orderid' => 0, 'usetime' => 0]);
            }
            $records = Db::name('member_commission_record')->where('aid', $order['aid'])
                ->where('type', 'photo')->where('orderid', $order['id'])->where('status', 'in', [0, 1])->select()->toArray();
            foreach ($records as $record) {
                if (intval($record['status']) === 1) {
                    $member = Db::name('member')->where('aid', $order['aid'])->where('id', $record['mid'])->find();
                    $wallet = 0;
                    $walletLevels = [];
                    if (getcustom('commission_send_wallet', $order['aid'])) {
                        $set = getAdminSet($order['aid'], 'commission_send_wallet,commission_send_wallet_levelids');
                        $wallet = intval($set['commission_send_wallet']);
                        $walletLevels = array_filter(explode(',', $set['commission_send_wallet_levelids']));
                    }
                    $toMoney = $wallet === 1 && $member && (empty($walletLevels) || in_array('-1', $walletLevels) || in_array($member['levelid'], $walletLevels));
                    if (floatval($record['commission']) > 0) {
                        if ($toMoney) {
                            $rs = \app\common\Member::addmoney($order['aid'], $record['mid'], -floatval($record['commission']), '主题订单退款追回佣金', 0, '', 0, ['canminus' => true]);
                        } else {
                            $rs = \app\common\Member::addcommission($order['aid'], $record['mid'], $record['frommid'], -floatval($record['commission']), '主题订单退款追回佣金', 0, 'withdraw_back', 0, 0, $record['id']);
                        }
                        if (!is_array($rs) || $rs['status'] != 1) throw new \RuntimeException('clawback commission failed');
                    }
                    if (intval($record['score']) > 0) {
                        $rs = \app\common\Member::addscore($order['aid'], $record['mid'], -intval($record['score']), '主题订单退款追回分销积分', 'photo', $order['bid'], 0, 1, ['canminus' => true]);
                        if (!is_array($rs) || $rs['status'] != 1) throw new \RuntimeException('clawback score failed');
                    }
                }
                Db::name('member_commission_record')->where('id', $record['id'])->update(['status' => 2, 'endtime' => time()]);
            }
            Db::name('photo_order')->where('id', $order['id'])->where('refund_status', 0)
                ->update(['refund_status' => 1, 'refund_time' => time(), 'status' => 5]);
            Db::commit();
            return true;
        } catch (\Throwable $e) {
            Db::rollback();
            writeLog('photo refund benefits failed id=' . $orderId . ' err=' . $e->getMessage(), 'photo');
            return false;
        }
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
