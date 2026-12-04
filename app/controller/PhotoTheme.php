<?php
/**
 * AI照相馆 · 主题模板管理
 * 主题独立计价，关联多个现有照片模板；生成与支付继续复用 photo_order 链路。
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;

class PhotoTheme extends Common
{
    /** 主题列表 */
    public function index()
    {
        if (request()->isAjax()) {
            $field = input('param.field', '');
            $direction = strtolower(input('param.order', '')) === 'asc' ? 'asc' : 'desc';
            $order = in_array($field, ['id', 'name', 'base_price', 'included_count', 'extra_price', 'sort', 'status', 'createtime'], true)
                ? $field . ' ' . $direction : 'sort desc,id desc';
            $where = [['aid', '=', aid], ['bid', '=', bid]];
            if (input('param.keyword')) $where[] = ['name', 'like', '%' . input('param.keyword') . '%'];
            if (input('?param.status') && input('param.status') !== '') $where[] = ['status', '=', input('param.status/d')];

            $count = Db::name('photo_theme')->where($where)->count();
            $list = Db::name('photo_theme')->where($where)->order($order)
                ->page(input('param.page/d', 1), input('param.limit/d', 20))->select()->toArray();
            $themeIds = array_map('intval', array_column($list, 'id'));
            $counts = $themeIds ? Db::name('photo_theme_template')->where('aid', aid)
                ->where('theme_id', 'in', $themeIds)->group('theme_id')->column('COUNT(*)', 'theme_id') : [];
            $salesCounts = $themeIds ? Db::name('photo_order')->where('aid', aid)
                ->where('theme_id', 'in', $themeIds)->where('status', 'in', [1, 2, 3])->where('isdel', 0)
                ->group('theme_id')->column('COUNT(*)', 'theme_id') : [];
            $coverMap = $themeIds ? Db::name('photo_template')->alias('t')
                ->join('photo_theme_template rel', 'rel.template_id=t.id')
                ->where('rel.aid', aid)->where('rel.theme_id', 'in', $themeIds)
                ->where('t.aid', aid)->where('t.bid', bid)->where('t.cover', '<>', '')
                ->field('rel.theme_id,t.cover')->order('t.sort desc,t.id asc')->select()->toArray() : [];
            foreach ($list as &$row) {
                $row['status_raw'] = intval($row['status']);
                $row['status'] = $this->effectiveStatus($row);
                $row['status_text'] = $this->statusText($row);
                $row['sales'] = intval($row['sales']) + intval(isset($salesCounts[$row['id']]) ? $salesCounts[$row['id']] : 0);
                $row['template_count'] = isset($counts[$row['id']]) ? intval($counts[$row['id']]) : 0;
                $row['base_price'] = floatval($row['base_price']);
                $row['extra_price'] = floatval($row['extra_price']);
                $row['included_count'] = intval($row['included_count']);
                $row['cover_url'] = '';
                foreach ($coverMap as $cover) {
                    if (intval($cover['theme_id']) === intval($row['id'])) {
                        $row['cover_url'] = PRE_URL . '/' . ltrim($cover['cover'], '/');
                        break;
                    }
                }
                if ($row['cover_url'] === '' && $row['cover']) $row['cover_url'] = PRE_URL . '/' . ltrim($row['cover'], '/');
                $row['price_rule'] = '基础价 ¥' . number_format($row['base_price'], 2) . '，含 ' . $row['included_count'] . ' 个';
                if ($row['extra_price'] > 0) {
                    $row['price_rule'] .= '，超出 ¥' . number_format($row['extra_price'], 2) . '/个';
                }
            }
            unset($row);
            return json(['code' => 0, 'msg' => '查询成功', 'count' => $count, 'data' => $list]);
        }
        return View::fetch();
    }

    /** 新增/编辑 */
    public function edit()
    {
        if (input('param.id')) {
            $info = Db::name('photo_theme')->where('aid', aid)->where('bid', bid)
                ->where('id', input('param.id/d'))->find();
            if (!$info) return json(['status' => 0, 'msg' => '主题不存在']);
            $selectedIds = Db::name('photo_theme_template')->where('aid', aid)
                ->where('theme_id', $info['id'])->order('id asc')->column('template_id');
            $selectedCategoryIds = Db::name('photo_theme_category')->where('aid', aid)
                ->where('theme_id', $info['id'])->order('id asc')->column('category_id');
        } else {
            $info = [
                'id' => '', 'name' => '', 'description' => '', 'cover' => '',
                'gid' => '', 'fwid' => '', 'tag_id' => 0,
                'sharetitle' => '', 'sharepic' => '', 'sharedesc' => '',
                'base_price' => '0.00', 'included_count' => 0, 'extra_price' => '0.00',
                'sales' => 0, 'member_level_discount_status' => -1, 'commissionset' => 0,
                'commissiondata1' => [], 'commissiondata2' => [], 'commissiondata3' => [],
                'scoredkmaxset' => 0, 'scoredkmaxval' => 0, 'showtj' => '-1,-2', 'gettj' => '-1',
                'start_time' => '', 'end_time' => '', 'start_hours' => '', 'end_hours' => '',
                'sort' => 0, 'status' => 1, 'select_mode' => 0, 'media_type' => 'photo',
            ];
            $selectedIds = [];
            $selectedCategoryIds = [];
        }
        $selectedCategoryIds = array_map('intval', $selectedCategoryIds);
        foreach (['gid', 'fwid'] as $field) {
            $info[$field] = isset($info[$field]) ? (string)$info[$field] : '';
            $info[$field . '_arr'] = $this->normalizeIdList($info[$field]);
        }
        foreach (['showtj', 'gettj'] as $field) {
            $info[$field] = isset($info[$field]) && $info[$field] !== '' ? (string)$info[$field] : '-1';
            $info[$field . '_arr'] = $this->normalizeConditionIds($info[$field], $field === 'showtj');
        }
        $commissionRows = [];
        foreach ([1, 2, 3] as $type) {
            $field = 'commissiondata' . $type;
            $info[$field] = json_decode(isset($info[$field]) ? $info[$field] : '', true);
            if (!is_array($info[$field])) $info[$field] = [];
            $commissionRows[$type] = $info[$field];
        }
        //模板地点兜底（复用商户地址字段形态：省市区+详细地址+经纬度；列由 install/photo_theme_location.sql 幂等新增）
        $info['province'] = isset($info['province']) ? (string)$info['province'] : '';
        $info['city'] = isset($info['city']) ? (string)$info['city'] : '';
        $info['district'] = isset($info['district']) ? (string)$info['district'] : '';
        $info['address'] = isset($info['address']) ? (string)$info['address'] : '';
        //经纬度空值回落北京默认（与商户编辑页 default 一致，保证地图初始化有有效中心点）
        $info['longitude'] = (isset($info['longitude']) && $info['longitude'] !== '') ? (string)$info['longitude'] : '116.39782905578613';
        $info['latitude'] = (isset($info['latitude']) && $info['latitude'] !== '') ? (string)$info['latitude'] : '39.90358020251377';
        $info['sharetitle'] = isset($info['sharetitle']) ? (string)$info['sharetitle'] : '';
        $info['sharedesc'] = isset($info['sharedesc']) ? (string)$info['sharedesc'] : '';
        $info['sharepic'] = isset($info['sharepic']) ? (string)$info['sharepic'] : '';
        $info['sharepic_url'] = $info['sharepic'] ? PRE_URL . '/' . ltrim($info['sharepic'], '/') : '';
        $info['cover_url'] = !empty($info['cover']) ? PRE_URL . '/' . ltrim($info['cover'], '/') : '';
        // 仅展示已上架且未被其他主题关联的照片模板；当前主题已关联模板仍可保留编辑。
        $usedByOthers = Db::name('photo_theme_template')->alias('rel')
            ->join('photo_theme theme', 'theme.id=rel.theme_id')
            ->where('rel.aid', aid)->where('theme.aid', aid)->where('theme.bid', bid)
            ->where('rel.template_id', '>', 0);
        if (!empty($info['id'])) $usedByOthers->where('rel.theme_id', '<>', $info['id']);
        $usedIds = $usedByOthers->column('rel.template_id');
        $query = Db::name('photo_template')->where('aid', aid)->where('bid', bid)
            ->where('media_type', 'photo')->where('photo_count', 1)->where('status', 1)
            ->field('id,name,cover,price,status')->order('sort desc,id asc');
        if ($usedIds) $query->where('id', 'not in', $usedIds);
        $templates = $query->select()->toArray();
        foreach ($templates as &$tpl) {
            $tpl['cover_url'] = $tpl['cover'] ? PRE_URL . '/' . ltrim($tpl['cover'], '/') : '';
            $tpl['checked'] = in_array(intval($tpl['id']), array_map('intval', $selectedIds), true) ? 1 : 0;
        }
        unset($tpl);
        // 主题封面不再单独维护，后台预览与C端均取关联模板封面。
        $info['cover_url'] = '';
        foreach ($templates as $tpl) {
            if ($tpl['checked'] && $tpl['cover_url']) { $info['cover_url'] = $tpl['cover_url']; break; }
        }
        View::assign('info', $info);
        View::assign('templates', $templates);
        View::assign('categories', PhotoCategory::cateOptions());
        View::assign('selectedCategoryIds', $selectedCategoryIds);
        // 适合标签：展示启用标签；当前主题已选中的停用标签保留展示以便回显，标注（已停用）。
        $selectedTagId = intval(isset($info['tag_id']) ? $info['tag_id'] : 0);
        $tagList = [];
        foreach (Db::name('photo_tag')->where('aid', aid)->order('sort desc,id asc')->select()->toArray() as $tag) {
            if (intval($tag['status']) !== 1 && intval($tag['id']) !== $selectedTagId) continue;
            $tag['disabled_text'] = intval($tag['status']) !== 1 ? '（已停用）' : '';
            $tagList[] = $tag;
        }
        View::assign('tagList', $tagList);
        View::assign('productGroups', Db::name('shop_group')->where('aid', aid)->order('sort desc,id asc')->select()->toArray());
        View::assign('productServices', Db::name('shop_fuwu')->where('aid', aid)->where('bid', bid)->order('sort desc,id asc')->select()->toArray());
        View::assign('memberLevels', Db::name('member_level')->where('aid', aid)->order('sort,id')->select()->toArray());
        View::assign('agentLevels', Db::name('member_level')->where('aid', aid)->where('can_agent', '<>', 0)->order('sort,id')->select()->toArray());
        View::assign('commissionRows', $commissionRows);
        return response(View::fetch())->header([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /** 保存 */
    public function save()
    {
        $info = input('post.info/a', []);
        if (empty($info['name'])) return json(['status' => 0, 'msg' => '请填写主题名称']);
        $info['name'] = trim((string)$info['name']);
        if (mb_strlen($info['name']) > 100) return json(['status' => 0, 'msg' => '主题名称不能超过100个字']);
        // 媒体类型：photo照片/video视频/music音乐（新建默认照片）
        $info['media_type'] = trim((string)(isset($info['media_type']) ? $info['media_type'] : 'photo'));
        if (!in_array($info['media_type'], ['photo', 'video', 'music'], true)) return json(['status' => 0, 'msg' => '媒体类型不合法']);
        $info['description'] = trim((string)(isset($info['description']) ? $info['description'] : ''));
        $info['gid'] = implode(',', $this->normalizeIdList(isset($info['gid']) ? $info['gid'] : []));
        $info['fwid'] = implode(',', $this->normalizeIdList(isset($info['fwid']) ? $info['fwid'] : []));
        foreach ([
            [$info['gid'], 'shop_group', '商品分组', false],
            [$info['fwid'], 'shop_fuwu', '商品服务', true],
        ] as $relation) {
            $error = $this->validateRelationIds($relation[0], $relation[1], $relation[2], $relation[3]);
            if ($error) return json(['status' => 0, 'msg' => $error]);
        }
        // 适合标签：单选可空（0=暂不设置）；选中时校验存在且归属当前租户。
        $info['tag_id'] = max(0, intval(isset($info['tag_id']) ? $info['tag_id'] : 0));
        if ($info['tag_id'] > 0 && !Db::name('photo_tag')->where('aid', aid)->where('id', $info['tag_id'])->count()) {
            return json(['status' => 0, 'msg' => '所选适合标签不存在，请刷新后重新选择']);
        }
        //模板地点：省市区+详细地址+经纬度（复用商户地址存储形态；经纬度由地图选点/搜索写入，选填）
        foreach (['province', 'city', 'district', 'address', 'longitude', 'latitude'] as $locField) {
            $info[$locField] = trim((string)(isset($info[$locField]) ? $info[$locField] : ''));
        }
        if (($info['longitude'] !== '' && !is_numeric($info['longitude'])) || ($info['latitude'] !== '' && !is_numeric($info['latitude']))) {
            return json(['status' => 0, 'msg' => '模板地点经纬度格式不正确']);
        }
        $info['sharetitle'] = mb_substr(trim((string)(isset($info['sharetitle']) ? $info['sharetitle'] : '')), 0, 255);
        $info['sharedesc'] = mb_substr(trim((string)(isset($info['sharedesc']) ? $info['sharedesc'] : '')), 0, 255);
        $info['sharepic'] = trim((string)(isset($info['sharepic']) ? $info['sharepic'] : ''));
        $info['sharepic'] = preg_replace('#^https?://[^/]+/#i', '', $info['sharepic']);
        $info['sharepic'] = preg_replace('#^/#', '', $info['sharepic']);
        $info['base_price'] = round(floatval(isset($info['base_price']) ? $info['base_price'] : 0), 2);
        $info['extra_price'] = round(floatval(isset($info['extra_price']) ? $info['extra_price'] : 0), 2);
        $info['included_count'] = max(0, intval(isset($info['included_count']) ? $info['included_count'] : 0));
        if ($info['base_price'] < 0 || $info['extra_price'] < 0) return json(['status' => 0, 'msg' => '价格不能为负数']);
        if ($info['included_count'] > 50) return json(['status' => 0, 'msg' => '包含模板数量不能超过50']);
        $info['sort'] = intval(isset($info['sort']) ? $info['sort'] : 0);
        $info['sales'] = max(0, intval(isset($info['sales']) ? $info['sales'] : 0));
        $info['member_level_discount_status'] = intval(isset($info['member_level_discount_status']) ? $info['member_level_discount_status'] : -1);
        if (!in_array($info['member_level_discount_status'], [-1, 0, 1], true)) return json(['status' => 0, 'msg' => '会员等级折扣配置错误']);
        $info['commissionset'] = intval(isset($info['commissionset']) ? $info['commissionset'] : 0);
        if (!in_array($info['commissionset'], [-1, 0, 1, 2, 3], true)) return json(['status' => 0, 'msg' => '分销设置错误']);
        foreach ([1, 2, 3] as $type) {
            $field = 'commissiondata' . $type;
            $rows = input('post.' . $field . '/a', []);
            $clean = [];
            $agentLevelIds = array_map('intval', Db::name('member_level')->where('aid', aid)->where('can_agent', '<>', 0)->column('id'));
            foreach (is_array($rows) ? $rows : [] as $levelId => $row) {
                $levelId = intval($levelId);
                if ($levelId <= 0 || !is_array($row) || !in_array($levelId, $agentLevelIds, true)) continue;
                foreach (['commission1', 'commission2'] as $key) {
                    $value = round(floatval(isset($row[$key]) ? $row[$key] : 0), $type === 3 ? 0 : 2);
                    if ($value < 0 || $value > 999999 || ($type === 1 && $value > 100)) return json(['status' => 0, 'msg' => '分销提成不能为负数，比例不能超过100%']);
                    $clean[$levelId][$key] = $value;
                }
            }
            $info[$field] = json_encode($clean);
        }
        $info['scoredkmaxset'] = intval(isset($info['scoredkmaxset']) ? $info['scoredkmaxset'] : 0);
        if (!in_array($info['scoredkmaxset'], [-1, 0, 1, 2], true)) return json(['status' => 0, 'msg' => '积分抵扣设置错误']);
        $info['scoredkmaxval'] = round(floatval(isset($info['scoredkmaxval']) ? $info['scoredkmaxval'] : 0), 2);
        if ($info['scoredkmaxval'] < 0) return json(['status' => 0, 'msg' => '积分抵扣上限不能为负数']);
        if ($info['scoredkmaxset'] == 1 && $info['scoredkmaxval'] > 100) return json(['status' => 0, 'msg' => '积分抵扣比例不能超过100%']);
        $info['showtj'] = $this->normalizeConditionCsv(input('post.info.showtj', '-1,-2'), true);
        $info['gettj'] = $this->normalizeConditionCsv(input('post.info.gettj', '-1'), false);
        $levelIds = array_map('intval', Db::name('member_level')->where('aid', aid)->column('id'));
        foreach (['showtj', 'gettj'] as $field) {
            foreach (explode(',', $info[$field]) as $levelId) {
                if (intval($levelId) > 0 && !in_array(intval($levelId), $levelIds, true)) {
                    return json(['status' => 0, 'msg' => '显示或购买条件中的会员等级不存在，请刷新后重新选择']);
                }
            }
        }
        $info['status'] = intval(isset($info['status']) ? $info['status'] : 0);
        if (!in_array($info['status'], [0, 1, 2, 3], true)) return json(['status' => 0, 'msg' => '主题状态错误']);
        // 选择模式：0=多选批量（主题基础价+超额费） 1=单选（按所选模板价格/计费方式下单）
        $info['select_mode'] = intval(isset($info['select_mode']) ? $info['select_mode'] : 0);
        if (!in_array($info['select_mode'], [0, 1], true)) return json(['status' => 0, 'msg' => '选择模式配置错误']);
        foreach (['start_time', 'end_time'] as $field) {
            $value = trim((string)(isset($info[$field]) ? $info[$field] : ''));
            $info[$field] = $value !== '' ? date('Y-m-d H:i:s', strtotime($value)) : null;
            if ($value !== '' && !$info[$field]) return json(['status' => 0, 'msg' => '上架时间格式错误']);
        }
        if ($info['status'] == 2 && (!$info['start_time'] || !$info['end_time'] || strtotime($info['start_time']) >= strtotime($info['end_time']))) {
            return json(['status' => 0, 'msg' => '请设置有效的上架开始和结束时间']);
        }
        foreach (['start_hours', 'end_hours'] as $field) {
            $value = trim((string)(isset($info[$field]) ? $info[$field] : ''));
            $info[$field] = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : '';
        }
        if ($info['status'] == 3 && ($info['start_hours'] === '' || $info['end_hours'] === '')) return json(['status' => 0, 'msg' => '请设置有效的上架周期']);
        if (!isset($info['cover'])) $info['cover'] = '';

        $cover = trim((string)(isset($info['cover']) ? $info['cover'] : ''));
        $cover = preg_replace('#^https?://[^/]+/#i', '', $cover);
        $cover = preg_replace('#^/#', '', $cover);
        $info['cover'] = $cover;

        $id = intval(isset($info['id']) ? $info['id'] : 0);
        unset($info['id']);
        // 创作分类多选：全部按数组解析、去重，关系表整体替换，避免只保存最后一项。
        $categoryIds = [];
        $rawCategoryIds = input('post.category_ids', []);
        // 商城式弹窗提交逗号分隔字符串；兼容直接传数组的调用。
        if (is_string($rawCategoryIds)) $rawCategoryIds = explode(',', $rawCategoryIds);
        foreach (is_array($rawCategoryIds) ? $rawCategoryIds : [] as $cid) {
            $cid = intval($cid);
            if ($cid > 0 && !in_array($cid, $categoryIds, true)) $categoryIds[] = $cid;
        }
        if ($categoryIds) {
            $validCount = Db::name('photo_category')->where('aid', aid)
                ->where('id', 'in', $categoryIds)->count();
            if ($validCount != count($categoryIds)) {
                return json(['status' => 0, 'msg' => '所选创作分类不存在，请刷新后重新选择']);
            }
        }

        $templateIds = [];
        $rawIds = input('post.template_ids/a', []);
        foreach (is_array($rawIds) ? $rawIds : [] as $tid) {
            $tid = intval($tid);
            if ($tid > 0 && !in_array($tid, $templateIds, true)) $templateIds[] = $tid;
        }
        if (!$templateIds) return json(['status' => 0, 'msg' => '请至少选择一个照片模板']);
        if (count($templateIds) > 50) return json(['status' => 0, 'msg' => '一个主题最多关联50个模板']);
        $validCount = Db::name('photo_template')->where('aid', aid)->where('bid', bid)
            ->where('media_type', 'photo')->where('photo_count', 1)->where('status', 1)
            ->where('id', 'in', $templateIds)->count();
        if ($validCount != count($templateIds)) {
            return json(['status' => 0, 'msg' => '所选模板包含不存在、已下架或不符合照片模板要求的数据']);
        }
        // 服务端再次校验模板未被其他主题占用，避免并发或绕过页面重复关联。
        $usedByOthers = Db::name('photo_theme_template')->alias('rel')
            ->join('photo_theme theme', 'theme.id=rel.theme_id')
            ->where('rel.aid', aid)->where('theme.aid', aid)->where('theme.bid', bid)
            ->where('rel.template_id', 'in', $templateIds);
        if ($id > 0) $usedByOthers->where('rel.theme_id', '<>', $id);
        if ($usedByOthers->count() > 0) {
            return json(['status' => 0, 'msg' => '所选模板已被其他主题关联，请刷新后重新选择']);
        }

        // 自动规则兜底：未选适合标签/未选创作分类时，按「名称+说明关键词规则 → 本次所选模板投票」补齐，
        // 与批量命令 photo:themeretune、编辑页「自动匹配」按钮共用 PhotoThemeRule，保证三者结论一致。
        if ($info['tag_id'] === 0 || !$categoryIds) {
            $votes = ['tags' => [], 'cates' => []];
            $tplRows = Db::name('photo_template')->where('aid', aid)->where('id', 'in', $templateIds)
                ->field('tag_id,cate_id')->select()->toArray();
            foreach ($tplRows as $tpl) {
                $tplTag = intval($tpl['tag_id']);
                $tplCate = intval($tpl['cate_id']);
                if ($tplTag > 0) $votes['tags'][$tplTag] = (isset($votes['tags'][$tplTag]) ? $votes['tags'][$tplTag] : 0) + 1;
                if ($tplCate > 0) $votes['cates'][$tplCate] = (isset($votes['cates'][$tplCate]) ? $votes['cates'][$tplCate] : 0) + 1;
            }
            $currentCates = $id > 0
                ? array_map('intval', Db::name('photo_theme_category')->where('aid', aid)->where('theme_id', $id)->column('category_id'))
                : [];
            $suggest = \app\common\PhotoThemeRule::match(aid, $info['name'], $info['description'], [
                'current' => $currentCates, 'tags' => $votes['tags'], 'cates' => $votes['cates'],
            ]);
            if ($info['tag_id'] === 0 && intval($suggest['tag']['status']) === 1) {
                $info['tag_id'] = intval($suggest['tag']['tag_id']);
            }
            if (!$categoryIds && intval($suggest['category']['status']) === 1) {
                $categoryIds = array_map('intval', $suggest['category']['ids']);
            }
        }

        $now = time();
        Db::startTrans();
        try {
            if ($id > 0) {
                $exists = Db::name('photo_theme')->where('aid', aid)->where('bid', bid)->where('id', $id)->find();
                if (!$exists) throw new \Exception('主题不存在');
                $info['updatetime'] = $now;
                Db::name('photo_theme')->where('aid', aid)->where('bid', bid)->where('id', $id)->update($info);
            } else {
                $info['aid'] = aid;
                $info['bid'] = bid;
                $info['createtime'] = $now;
                $info['updatetime'] = $now;
                $id = Db::name('photo_theme')->insertGetId($info);
            }
            Db::name('photo_theme_template')->where('aid', aid)->where('theme_id', $id)->delete();
            $rows = [];
            foreach ($templateIds as $tid) {
                $rows[] = ['aid' => aid, 'theme_id' => $id, 'template_id' => $tid, 'createtime' => $now];
            }
            Db::name('photo_theme_template')->insertAll($rows);
            Db::name('photo_theme_category')->where('aid', aid)->where('theme_id', $id)->delete();
            if ($categoryIds) {
                $categoryRows = [];
                foreach ($categoryIds as $cid) {
                    $categoryRows[] = ['aid' => aid, 'theme_id' => $id, 'category_id' => $cid, 'createtime' => $now];
                }
                Db::name('photo_theme_category')->insertAll($categoryRows);
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            return json(['status' => 0, 'msg' => $e->getMessage() ?: '保存失败']);
        }
        \app\common\System::plog(($id ? '编辑' : '添加') . 'AI照相馆主题' . $id . '（' . $info['name'] . '）');
        return json(['status' => 1, 'msg' => '保存成功', 'url' => (string)url('index')]);
    }

    /** 封面人脸识别自动打标（勾选关联模板后前端调用；服务不可用时返回提示，前端降级手动选） */
    public function aiTagSuggest()
    {
        $image = input('post.image', '');
        $name = input('post.name', '');
        return json(\app\common\PhotoAiTag::suggestAll(aid, $image, $name));
    }

    /**
     * 主题「自动匹配」：不依赖封面图，按主题名称+说明的关键词规则匹配适合标签与创作分类，
     * 规则不命中时退化为「现有挂载最深节点 / 已关联模板投票」。与 photo:themeretune 同一套规则。
     */
    public function themeAutoMatch()
    {
        $name = trim((string)input('post.name', ''));
        if ($name === '') return json(['status' => 0, 'msg' => '请先填写主题名称']);
        $description = trim((string)input('post.description', ''));
        $themeId = intval(input('post.id', 0));
        $current = [];
        $votes = ['tags' => [], 'cates' => []];
        if ($themeId > 0) {
            $current = array_map('intval', Db::name('photo_theme_category')->where('aid', aid)
                ->where('theme_id', $themeId)->column('category_id'));
            $votes = \app\common\PhotoThemeRule::templateVotes(aid, $themeId);
        }
        $rs = \app\common\PhotoThemeRule::match(aid, $name, $description, [
            'current' => $current, 'tags' => $votes['tags'], 'cates' => $votes['cates'],
        ]);
        $tagId = intval($rs['tag']['status']) === 1 ? intval($rs['tag']['tag_id']) : 0;
        $cateIds = intval($rs['category']['status']) === 1 ? array_map('intval', $rs['category']['ids']) : [];
        return json(['status' => 1, 'data' => [
            'tag_id' => $tagId,
            'tag_name' => $tagId > 0 ? trim((string)$rs['tag']['tag_name']) : '不限',
            'tag_source' => $rs['tag']['source'],
            'category_ids' => $cateIds, 'category_names' => $rs['category']['names'],
            'category_source' => $rs['category']['source'],
        ]]);
    }

    private function statusText($theme)
    {
        $status = intval(isset($theme['status_raw']) ? $theme['status_raw'] : $theme['status']);
        if ($status === 0) return '未上架';
        if ($status === 1) return '已上架';
        $theme['status'] = $status;
        if ($status === 2) return $this->effectiveStatus($theme) ? '定时上架中' : '定时未生效';
        if ($status === 3) return $this->effectiveStatus($theme) ? '周期上架中' : '周期外';
        return '未知状态';
    }

    /** 商城式定时/周期上架状态，列表和C端共用 */
    private function effectiveStatus($theme)
    {
        $status = intval($theme['status']);
        if ($status === 2) {
            return !empty($theme['start_time']) && !empty($theme['end_time']) && strtotime($theme['start_time']) <= time() && strtotime($theme['end_time']) >= time() ? 1 : 0;
        }
        if ($status === 3) {
            $start = $theme['start_hours'];
            $end = $theme['end_hours'];
            if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) return 0;
            $now = date('H:i');
            return ($start < $end && $start <= $now && $now <= $end) || ($start >= $end && ($start <= $now || $now <= $end)) ? 1 : 0;
        }
        return $status === 1 ? 1 : 0;
    }

    /** 显示/购买条件允许 -1 所有人及 0 关注用户，显示条件额外允许 -2 未登录用户 */
    private function normalizeConditionIds($value, $allowGuest = false)
    {
        if (is_string($value)) $value = explode(',', $value);
        $ids = [];
        foreach (is_array($value) ? $value : [] as $id) {
            $id = intval($id);
            if (($id >= -1 || ($allowGuest && $id === -2)) && !in_array($id, $ids, true)) $ids[] = $id;
        }
        return $ids;
    }

    private function normalizeConditionCsv($value, $allowGuest = false)
    {
        $ids = $this->normalizeConditionIds($value, $allowGuest);
        return $ids ? implode(',', $ids) : '-1';
    }

    /** 将数组或逗号分隔字符串统一为去重后的正整数 ID 列表 */
    private function normalizeIdList($value)
    {
        if (is_string($value)) $value = explode(',', $value);
        $ids = [];
        foreach (is_array($value) ? $value : [] as $id) {
            $id = intval($id);
            if ($id > 0 && !in_array($id, $ids, true)) $ids[] = $id;
        }
        return $ids;
    }

    /** 校验主题引用的商城分类、分组、服务均属于当前租户 */
    private function validateRelationIds($csv, $table, $label, $withBid = false)
    {
        $ids = $this->normalizeIdList($csv);
        if (!$ids) return '';
        $query = Db::name($table)->where('aid', aid)->where('id', 'in', $ids);
        if ($withBid) $query->where('bid', bid);
        if ($query->count() != count($ids)) return '所选' . $label . '不存在或无权使用，请刷新后重新选择';
        return '';
    }

    /** 批量改价弹窗页（应用范围：已勾选 ids 或 媒体类型+创作分类筛选） */
    public function batchPrice()
    {
        View::assign('cateOptions', \app\controller\PhotoCategory::cateOptions());
        View::assign('checkedIds', trim((string)input('param.ids', '')));
        return View::fetch();
    }

    /** 批量改价范围条件（勾选 ids 优先；媒体类型看关联模板、创作分类含自身+子孙两级，通过关联表 EXISTS；preview 与执行共用单一口径） */
    private function applyBatchPriceScope($query)
    {
        $query->where('aid', aid)->where('bid', bid);
        $ids = array_filter(array_map('intval', (array)input('post.ids/a', [])));
        if ($ids) return $query->where('id', 'in', $ids);
        $mediaType = trim((string)input('post.media_type', ''));
        if (in_array($mediaType, ['photo', 'video'], true)) {
            $query->whereExists(function ($q) use ($mediaType) {
                $q->name('photo_theme_template')->alias('rel')
                    ->join('photo_template t', 't.id = rel.template_id')
                    ->whereRaw('rel.theme_id = ddwx_photo_theme.id')
                    ->where('rel.aid', aid)->where('t.aid', aid)->where('t.bid', bid)
                    ->where('t.media_type', $mediaType);
            });
        }
        $cateId = input('post.cate_id/d', 0);
        if ($cateId > 0) {
            $cids = [$cateId];
            $kids = array_map('intval', Db::name('photo_category')->where('aid', aid)->where('pid', 'in', $cids)->column('id'));
            if ($kids) {
                $g3 = array_map('intval', Db::name('photo_category')->where('aid', aid)->where('pid', 'in', $kids)->column('id'));
                $cids = array_merge($cids, $kids, $g3);
            }
            $cids = array_values(array_unique($cids));
            $query->whereExists(function ($q) use ($cids) {
                $q->name('photo_theme_category')->alias('tc')
                    ->whereRaw('tc.theme_id = ddwx_photo_theme.id')
                    ->where('tc.aid', aid)
                    ->where('tc.category_id', 'in', $cids);
            });
        }
        return $query;
    }

    /** 批量改价执行（基础价/超出单价/包含张数，未勾选启用项不改；preview=1 仅返回影响数量与单选模式占比） */
    public function doBatchPrice()
    {
        if (input('post.preview/d')) {
            $count = $this->applyBatchPriceScope(Db::name('photo_theme'))->count();
            $single = $this->applyBatchPriceScope(Db::name('photo_theme'))->where('select_mode', 1)->count();
            return json(['status' => 1, 'count' => $count, 'single' => $single]);
        }
        $upd = [];
        foreach ([['enable_base', 'base_price', '基础价', true], ['enable_extra', 'extra_price', '超出单价', true], ['enable_included', 'included_count', '包含张数', false]] as $f) {
            if (!input('post.' . $f[0] . '/d')) continue;
            $val = (string)input('post.' . $f[1], '');
            if ($f[3]) {
                if ($val === '' || !is_numeric($val) || floatval($val) < 0) return json(['status' => 0, 'msg' => '请填写正确的' . $f[2] . '（不小于0）']);
                $upd[$f[1]] = floatval($val);
            } else {
                if ($val === '' || !preg_match('/^\d+$/', $val)) return json(['status' => 0, 'msg' => '请填写正确的' . $f[2] . '（非负整数）']);
                $upd[$f[1]] = intval($val);
            }
        }
        if (!$upd) return json(['status' => 0, 'msg' => '请至少勾选一项要修改的内容']);
        $ids = $this->applyBatchPriceScope(Db::name('photo_theme'))->column('id');
        if (!$ids) return json(['status' => 0, 'msg' => '没有符合条件的主题']);
        $upd['updatetime'] = time();
        Db::name('photo_theme')->where('aid', aid)->where('bid', bid)->where('id', 'in', $ids)->update($upd);
        $fields = [];
        if (isset($upd['base_price'])) $fields[] = '基础价=' . $upd['base_price'] . '元';
        if (isset($upd['extra_price'])) $fields[] = '超出单价=' . $upd['extra_price'] . '元';
        if (isset($upd['included_count'])) $fields[] = '包含张数=' . $upd['included_count'];
        \app\common\System::plog('批量修改AI照相馆主题计价 ' . count($ids) . ' 个（' . implode('，', $fields) . '）');
        return json(['status' => 1, 'msg' => '已修改 ' . count($ids) . ' 个主题']);
    }

    /** 快捷上下架 */
    public function setst()
    {
        $id = input('post.id/d');
        $status = input('post.st/d') ? 1 : 0;
        if (!$id) return json(['status' => 0, 'msg' => '参数错误']);
        $result = Db::name('photo_theme')->where('aid', aid)->where('bid', bid)->where('id', $id)
            ->update(['status' => $status, 'updatetime' => time()]);
        if (!$result) return json(['status' => 0, 'msg' => '主题不存在']);
        \app\common\System::plog('AI照相馆主题' . ($status ? '上架' : '下架') . '，ID：' . $id);
        return json(['status' => 1, 'msg' => ($status ? '上架' : '下架') . '成功']);
    }

    /** 删除主题及关联关系，历史订单快照不受影响 */
    public function del()
    {
        $ids = array_filter(array_map('intval', (array)input('post.ids/a', [])));
        if (!$ids) return json(['status' => 0, 'msg' => '参数错误']);
        Db::startTrans();
        try {
            $ids = Db::name('photo_theme')->where('aid', aid)->where('bid', bid)->where('id', 'in', $ids)->column('id');
            if (!$ids) throw new \Exception('主题不存在');
            Db::name('photo_theme_template')->where('aid', aid)->where('theme_id', 'in', $ids)->delete();
            Db::name('photo_theme_category')->where('aid', aid)->where('theme_id', 'in', $ids)->delete();
            Db::name('photo_theme')->where('aid', aid)->where('bid', bid)->where('id', 'in', $ids)->delete();
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            return json(['status' => 0, 'msg' => $e->getMessage() ?: '删除失败']);
        }
        \app\common\System::plog('删除AI照相馆主题' . implode(',', $ids));
        return json(['status' => 1, 'msg' => '删除成功']);
    }
}
