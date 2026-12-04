<?php
/**
 * AI照片模板 - 页面设计装修组件渲染器
 * temp = 'aitpl'，参照 ProductComponent（商品组件）实现：
 *   aitplfrom=0 手动选择：按 data 里 proid 实时重查模板或主题（保持所选顺序）
 *   aitplfrom=1 自动跟随：按 bid/category/group 过滤、sortby 排序、proshownum 数量拉取
 * 输出统一字段：proid/name/pic/price/pricetxt/pricetype/media_type/category/hrefurl
 * 分页契约与 ProductComponent 一致：PAGE_SIZE=20，params.pagination=1 且请求来自
 * ApiIndex/index 或 ApiDesigner/getAitplList（version_code>=2710）时启用，proshownum
 * 为展示总量上限；未开启分页时 page>1 返回空数组防重复加载。
 * 渲染端组件：uniapp components/dp-aitpl（需编译部署 H5 产物生效）
 */

namespace app\common\render;

use think\facade\Db;

class AitplComponent extends AbstractComponent
{
    // 分页大小（与商品组件一致）
    const PAGE_SIZE = 20;

    public function paginate($params)
    {
        return $this->formatAutomaticData($params);
    }

    /**
     * 组件输出：主题模板且开启筛选功能时，聚合各维度可筛选项（分类/分组/适合标签/地点/媒体类型）随组件输出
     */
    public function render()
    {
        $out = parent::render();
        if ($out['params']['aitpltype'] === 'theme' && $out['params']['filteron'] == '1') {
            $out['filteropts'] = $this->buildFilterOpts($out['params'], $out['data']);
        }
        return $out;
    }

    protected function formatParams($params)
    {
        $params['aitpltype'] = $params['aitpltype'] ?? 'template';
        if (!in_array($params['aitpltype'], ['template', 'theme'], true)) $params['aitpltype'] = 'template';
        $params['aitplfrom'] = $params['aitplfrom'] ?? '1';
        $params['style'] = $params['style'] ?? '2';
        $params['sortby'] = $params['sortby'] ?? 'sort';
        $params['proshownum'] = intval($params['proshownum'] ?? 6);
        if ($params['proshownum'] <= 0) $params['proshownum'] = 6;
        $params['showname'] = $params['showname'] ?? '1';
        $params['showprice'] = $params['showprice'] ?? '1';
        $params['showvideo'] = $params['showvideo'] ?? '1';
        $params['probgradius'] = $params['probgradius'] ?? 12;
        $params['picbgradius'] = $params['picbgradius'] ?? 0;
        //自动跟随筛选：所属商家（''=全部商家，0=自营）/模板分类（0=全部）/模板分组（仅主题模板）
        $params['bid'] = isset($params['bid']) ? (string)$params['bid'] : '';
        $params['category'] = intval($params['category'] ?? 0);
        $params['group'] = is_array($params['group'] ?? null) ? $params['group'] : [];
        $params['pagination'] = $params['pagination'] ?? '0';
        //筛选功能（仅主题模板支持）：filteron 总开关 + 按分类/分组/适合标签/地点/媒体类型维度启用开关
        $params['filteron'] = isset($params['filteron']) ? (string)$params['filteron'] : '0';
        $params['filtercate'] = isset($params['filtercate']) ? (string)$params['filtercate'] : '0';
        $params['filtergroup'] = isset($params['filtergroup']) ? (string)$params['filtergroup'] : '0';
        $params['filtertag'] = isset($params['filtertag']) ? (string)$params['filtertag'] : '0';
        $params['filterlocation'] = isset($params['filterlocation']) ? (string)$params['filterlocation'] : '0';
        $params['filtermedia'] = isset($params['filtermedia']) ? (string)$params['filtermedia'] : '0';
        //筛选维度顺序（管理员可调）与 C 端显示名称（空=默认名）；兼容旧数据 CSV 串/JSON 串
        $defaultOrder = ['cate', 'group', 'tag', 'location', 'media'];
        if (is_array($params['filterorder'] ?? null)) {
            //array_intersect 保留首数组顺序：必须以输入序为首参，再去重、补缺省维度
            $params['filterorder'] = array_values(array_unique(array_intersect($params['filterorder'], $defaultOrder)));
            foreach ($defaultOrder as $dk) { if (!in_array($dk, $params['filterorder'], true)) $params['filterorder'][] = $dk; }
        } elseif (is_string($params['filterorder'] ?? null) && $params['filterorder'] !== '') {
            $params['filterorder'] = array_values(array_unique(array_intersect(explode(',', $params['filterorder']), $defaultOrder)));
            foreach ($defaultOrder as $dk) { if (!in_array($dk, $params['filterorder'], true)) $params['filterorder'][] = $dk; }
        } else {
            $params['filterorder'] = $defaultOrder;
        }
        $labels = $params['filterlabels'] ?? null;
        if (is_string($labels)) $labels = json_decode($labels, true);
        $params['filterlabels'] = is_array($labels) ? $labels : [];
        //维度显示序号（面板数字输入，越大越靠前）：归一化为五维数值对象随组件输出；
        //实际呈现顺序以 filterorder 为准（面板输入序号时已同步重排）
        $weights = $params['filterweights'] ?? null;
        if (is_string($weights)) $weights = json_decode($weights, true);
        $weights = is_array($weights) ? $weights : [];
        $wnorm = [];
        foreach ($defaultOrder as $dk) { $wnorm[$dk] = isset($weights[$dk]) ? floatval($weights[$dk]) : 0.0; }
        $params['filterweights'] = $wnorm;
        return $params;
    }

    protected function formatData($data, $params)
    {
        $aid = $this['aid'];
        $where = [];
        $where[] = ['aid', '=', $aid];
        $where[] = ['status', '=', 1];
        $newdata = [];

        if ($params['aitplfrom'] == '0') { //手动选择：按 proid 保序重查
            $proids = [];
            foreach ($data as $d) {
                if (!empty($d['proid'])) $proids[] = intval($d['proid']);
            }
            if ($proids) {
                if ($params['aitpltype'] === 'theme') {
                    $list = Db::name('photo_theme')
                        ->field('id,name,description,cover,base_price,included_count,extra_price,gid,tag_id,city,media_type')
                        ->where($where)->where('id', 'in', $proids)->select()->toArray();
                } else {
                    $list = Db::name('photo_template')
                        ->field('id,name,category,media_type,price,point_price,charge_mode,cover')
                        ->where($where)->where('id', 'in', $proids)->select()->toArray();
                }
                $tplmap = [];
                foreach ($list as $item) { $tplmap[$item['id']] = $item; }
                foreach ($proids as $pid) { if (isset($tplmap[$pid])) $newdata[] = $tplmap[$pid]; }
            }
            return $this->formatAitplRows($newdata, $params);
        }
        //自动跟随：按条件过滤排序拉取（支持分页）
        return $this->formatAutomaticData($params);
    }

    /**
     * 自动跟随：按 bid/category/group 过滤、sortby 排序，分页机制与 ProductComponent 一致
     */
    private function formatAutomaticData($params)
    {
        $aid = $this['aid'];
        $isTheme = $params['aitpltype'] === 'theme';
        $where = [];
        $where[] = ['aid', '=', $aid];
        $where[] = ['status', '=', 1];
        //所属商家筛选（''=全部商家，0=自营，其它为指定商户）
        if ($params['bid'] !== '') $where[] = ['bid', '=', intval($params['bid'])];
        //模板分类筛选：选择一级分类自动包含其启用子分类
        if ($params['category']) {
            $cateIds = $this->getCateIds($params['category']);
            if ($isTheme) {
                $themeIds = Db::name('photo_theme_category')->where('aid', $aid)->where('category_id', 'in', $cateIds)->column('theme_id');
                $where[] = ['id', 'in', $themeIds ? $themeIds : [0]];
            } else {
                $where[] = ['cate_id', 'in', $cateIds];
            }
        }
        //C 端筛选（dp-aitpl 选中态经 getAitplList 透传，不存库；仅主题模板且开启筛选时生效）
        $fGstr = [];
        if ($isTheme && $params['filteron'] == '1') {
            $fCate = intval($params['filter_cate'] ?? 0);
            if ($fCate > 0) {
                $tids = Db::name('photo_theme_category')->where('aid', $aid)->where('category_id', $fCate)->column('theme_id');
                $where[] = ['id', 'in', $tids ? $tids : [0]];
            }
            $fGroup = isset($params['filter_group']) ? (string)$params['filter_group'] : '';
            if ($fGroup === '0') {
                $fGstr[] = "(gid is null or gid='')";
            } elseif ($fGroup !== '' && intval($fGroup) > 0) {
                $fGstr[] = "find_in_set(" . intval($fGroup) . ",gid)";
            }
            $fTag = intval($params['filter_tag'] ?? 0);
            if ($fTag > 0) $where[] = ['tag_id', '=', $fTag];
            //地点：按主题「模板地点」的城市精确匹配（'all'/空=全部）
            $fLoc = isset($params['filter_location']) ? (string)$params['filter_location'] : '';
            if ($fLoc !== '' && $fLoc !== 'all') $where[] = ['city', '=', $fLoc];
            //媒体类型：photo/video/music 精确匹配（'all'/空=全部）
            $fMedia = isset($params['filter_media']) ? (string)$params['filter_media'] : '';
            if (in_array($fMedia, ['photo', 'video', 'music'], true)) $where[] = ['media_type', '=', $fMedia];
        }
        //排序（photo_template 无销量字段，销量排序仅主题模板支持，回落默认排序）
        $order = 'sort desc,id asc';
        if ($params['sortby'] == 'createtimedesc') $order = 'id desc';
        elseif ($params['sortby'] == 'createtime') $order = 'id asc';
        elseif ($params['sortby'] == 'sales' && $isTheme) $order = 'sales desc,sort desc';
        elseif ($params['sortby'] == 'rand') $order = Db::raw('rand()');
        //模板分组筛选（仅主题模板，gid 为分组ID逗号串，语义与商品组件 giddata 一致）
        $gstr = [];
        if ($isTheme && $params['group']) {
            foreach ($params['group'] as $gid => $istrue) {
                if ($istrue !== true && $istrue != 'true') continue;
                if ($gid === 'all') {
                    $gstr[] = "1=1";
                } elseif (intval($gid) == 0) {
                    $gstr[] = "(gid is null or gid='')";
                } else {
                    $gstr[] = "find_in_set(" . intval($gid) . ",gid)";
                }
            }
        }

        $proshownum = intval($params['proshownum']);
        $pageSize = self::PAGE_SIZE;
        $requestUrl = request()->controller() . '/' . request()->action();
        $page = input('param.page/d', 1);
        // 判断是否启用分页（与商品组件同口径）
        $enablePagination = false;
        if (input('param.version_code', 2640) >= 2710) {
            if (in_array($requestUrl, ['ApiIndex/index', 'ApiDesigner/getAitplList']) && $params['pagination'] == '1') {
                $enablePagination = true;
            }
        }
        if ($isTheme) {
            $query = Db::name('photo_theme')->field('id,name,description,cover,base_price,included_count,extra_price,gid,tag_id,city,media_type')->where($where);
        } else {
            $query = Db::name('photo_template')->field('id,name,category,media_type,price,point_price,charge_mode,cover')->where($where);
        }
        if ($gstr) $query->whereRaw('(' . implode(' or ', $gstr) . ')');
        if ($fGstr) $query->whereRaw('(' . implode(' or ', $fGstr) . ')');
        if ($enablePagination) {
            // 开启分页时，每页数量固定应为 pageSize，proshownum 为展示总量上限
            $offset = ($page - 1) * $pageSize;
            $maxpage = ceil($proshownum / $pageSize);
            if ($proshownum > $pageSize) {
                if ($page * $pageSize > $proshownum) {
                    $pageSize = max($proshownum - ($page - 1) * $pageSize, 0);
                }
            } else { //如果数量小于 pageSize ，则使用proshownum数量
                $pageSize = $proshownum;
                $maxpage = 1;
            }
            if ($pageSize <= 0 || $page > $maxpage) {
                $rows = [];
            } else {
                $rows = $query->order($order)->limit($offset, $pageSize)->select()->toArray();
            }
        } else {
            //未开启分页 page大于1 时，返回空数组 前端已增加判断，这里是避免重复加载
            if ($page > 1) {
                $rows = [];
            } else {
                $rows = $query->order($order)->limit($proshownum)->select()->toArray();
            }
        }
        return $this->formatAitplRows($rows, $params);
    }

    /**
     * 统一行格式化：主题模板统计可多选模板数并取首图做封面，剔除无可用模板的主题；
     * 普通模板按计费方式输出价格文案与跳转链接
     */
    private function formatAitplRows($newdata, $params)
    {
        $aid = $this['aid'];
        $isTheme = $params['aitpltype'] === 'theme';
        $counts = [];
        $coverMap = [];
        if ($isTheme) {
            $themeIds = array_map('intval', array_column($newdata, 'id'));
            if ($themeIds) {
                $rows = Db::name('photo_template')->alias('t')
                    ->join('photo_theme_template rel', 'rel.template_id=t.id')
                    ->join('photo_theme th', 'th.id=rel.theme_id')
                    ->where('rel.aid', $aid)->where('rel.theme_id', 'in', $themeIds)
                    ->where('th.aid', $aid)->where('t.aid', $aid)->whereRaw('t.bid=th.bid')
                    ->where('t.status', 1)->where('t.media_type', 'photo')->where('t.photo_count', 1)
                    ->field('rel.theme_id,t.cover')->order('t.sort desc,t.id asc')->select()->toArray();
                foreach ($rows as $row) {
                    $themeId = intval($row['theme_id']);
                    if (!isset($counts[$themeId])) $counts[$themeId] = 0;
                    $counts[$themeId]++;
                    if (!empty($row['cover'])) $coverMap[$themeId][] = $row['cover'];
                }
            }
            $newdata = array_values(array_filter($newdata, function ($item) use ($counts) {
                return !empty($counts[$item['id']]);
            }));
        }

        //筛选辅助字段（仅主题模板）：挂载分类/分组/适合标签，供 C 端本地过滤
        $cateMap = [];
        if ($isTheme && $newdata) {
            $rids = array_map('intval', array_column($newdata, 'id'));
            $crows = Db::name('photo_theme_category')->field('theme_id,category_id')->where('aid', $aid)->where('theme_id', 'in', $rids)->select()->toArray();
            foreach ($crows as $cr) {
                if (!isset($cateMap[$cr['theme_id']])) $cateMap[$cr['theme_id']] = [];
                $cateMap[$cr['theme_id']][] = intval($cr['category_id']);
            }
        }

        $domain = PRE_URL;
        foreach ($newdata as &$item) {
            $item['proid'] = $item['id'];
            if ($isTheme && !empty($coverMap[$item['id']])) {
                $item['cover'] = $coverMap[$item['id']][0];
            }
            $item['pic'] = $item['cover'] ? \app\common\PhotoThumb::url($item['cover']) : '';// 组件卡片封面用缩略图（移动端提速）
            if ($isTheme) {
                $item['_cate_ids'] = isset($cateMap[$item['id']]) ? $cateMap[$item['id']] : [];
                $item['_gids'] = !empty($item['gid']) ? array_map('intval', explode(',', (string)$item['gid'])) : [];
                $item['_tag_id'] = intval($item['tag_id'] ?? 0);
                $item['_loc_city'] = (string)($item['city'] ?? '');
                $item['_media_type'] = (string)($item['media_type'] ?? 'photo');
                unset($item['gid'], $item['tag_id'], $item['city']);
                $item['base_price'] = floatval($item['base_price']);
                $item['extra_price'] = floatval($item['extra_price']);
                $item['included_count'] = intval($item['included_count']);
                $item['template_count'] = isset($counts[$item['id']]) ? intval($counts[$item['id']]) : 0;
                $item['price'] = $item['base_price'];
                $item['media_type'] = 'photo';
                $item['category'] = 'theme';
                $item['pricetype'] = $item['base_price'] == 0 ? 'free' : 'money';
                $item['pricetxt'] = '基础价 ¥' . number_format($item['base_price'], 2) . ' 含' . $item['included_count'] . '个';
                $item['hrefurl'] = 'url::' . $domain . '/h5/photo/theme.html?id=' . $item['id'];
            } else {
                $item['price'] = floatval($item['price']);
                $item['point_price'] = intval($item['point_price']);
                if ($item['charge_mode'] == 'point') {
                    $item['pricetype'] = 'point';
                    $item['pricetxt'] = $item['point_price'] . '积分';
                } elseif ($item['price'] == 0) {
                    $item['pricetype'] = 'free';
                    $item['pricetxt'] = '免费';
                } else {
                    $item['pricetype'] = 'money';
                    $item['pricetxt'] = '¥' . $item['price'];
                }
                $item['hrefurl'] = 'url::' . $domain . '/h5/photo/template.html?id=' . $item['id'];
                unset($item['charge_mode'], $item['point_price']);
            }
            unset($item['cover']);
        }
        unset($item);

        return $newdata;
    }

    /**
     * 筛选选项聚合（仅主题模板开启筛选时）：手动=已选主题；自动=过滤范围全量主题（不含 C 端筛选）
     * 分类取主题实际挂载的启用分类；分组按 gid 聚合取 shop_group 名称（含「无分组」项）；
     * 适合标签取范围内主题引用的启用 photo_tag
     */
    private function buildFilterOpts($params, $data)
    {
        $aid = $this['aid'];
        if ($params['aitplfrom'] == '0') {
            $ids = array_map('intval', array_column((array)$data, 'proid'));
            $themes = $ids ? Db::name('photo_theme')->field('id,gid,tag_id,city,media_type')->where('aid', $aid)->where('status', 1)->where('id', 'in', $ids)->select()->toArray() : [];
        } else {
            $where = [];
            $where[] = ['aid', '=', $aid];
            $where[] = ['status', '=', 1];
            if ($params['bid'] !== '') $where[] = ['bid', '=', intval($params['bid'])];
            if ($params['category']) {
                $cateIds = $this->getCateIds($params['category']);
                $themeIds = Db::name('photo_theme_category')->where('aid', $aid)->where('category_id', 'in', $cateIds)->column('theme_id');
                $where[] = ['id', 'in', $themeIds ? $themeIds : [0]];
            }
            $gstr = [];
            foreach ((array)$params['group'] as $gid => $istrue) {
                if ($istrue !== true && $istrue != 'true') continue;
                if ($gid === 'all') {
                    $gstr[] = "1=1";
                } elseif (intval($gid) == 0) {
                    $gstr[] = "(gid is null or gid='')";
                } else {
                    $gstr[] = "find_in_set(" . intval($gid) . ",gid)";
                }
            }
            $query = Db::name('photo_theme')->field('id,gid,tag_id,city,media_type')->where($where);
            if ($gstr) $query->whereRaw('(' . implode(' or ', $gstr) . ')');
            $themes = $query->select()->toArray();
        }
        $opts = ['cate' => [], 'group' => [], 'tag' => [], 'location' => [], 'media' => []];
        if (!$themes) return $opts;
        $ids = array_column($themes, 'id');
        //分类：范围内主题实际挂载的启用分类
        if ($params['filtercate'] == '1') {
            $cateIds = Db::name('photo_theme_category')->where('aid', $aid)->where('theme_id', 'in', $ids)->column('category_id');
            if ($cateIds) {
                $opts['cate'] = Db::name('photo_category')->field('id,name')->where('aid', $aid)->where('status', 1)->where('id', 'in', array_values(array_unique(array_map('intval', $cateIds))))->order('sort desc,id')->select()->toArray();
            }
        }
        //分组：gid 拆分聚合（名称取 shop_group），范围内存在未分组主题时追加「无分组」项
        if ($params['filtergroup'] == '1') {
            $gidset = [];
            $hasEmpty = false;
            foreach ($themes as $t) {
                if ($t['gid'] === null || $t['gid'] === '') { $hasEmpty = true; continue; }
                foreach (explode(',', (string)$t['gid']) as $g) {
                    if ($g !== '') $gidset[] = intval($g);
                }
            }
            $gidset = array_values(array_unique($gidset));
            $grows = $gidset ? Db::name('shop_group')->field('id,name')->where('aid', $aid)->where('id', 'in', $gidset)->order('sort desc,id')->select()->toArray() : [];
            if ($hasEmpty) $grows[] = ['id' => 0, 'name' => '无分组'];
            $opts['group'] = $grows;
        }
        //适合标签：范围内主题引用的启用标签（photo_tag）
        if ($params['filtertag'] == '1') {
            $tagIds = array_values(array_unique(array_filter(array_map('intval', array_column($themes, 'tag_id')))));
            if ($tagIds) {
                $opts['tag'] = Db::name('photo_tag')->field('id,name')->where('aid', $aid)->where('status', 1)->where('id', 'in', $tagIds)->order('sort desc,id')->select()->toArray();
            }
        }
        //地点：范围内主题「模板地点」的城市去重聚合（选项 id=城市名，C 端按 city 精确匹配）
        if ($params['filterlocation'] == '1') {
            $cities = array_values(array_unique(array_filter(array_map('trim', array_map('strval', array_column($themes, 'city'))))));
            sort($cities);
            foreach ($cities as $c) { $opts['location'][] = ['id' => $c, 'name' => $c]; }
        }
        //媒体类型：范围内主题 media_type 去重（photo/video/music，名称固定映射）
        if ($params['filtermedia'] == '1') {
            $mediaNames = ['photo' => '照片', 'video' => '视频', 'music' => '音乐'];
            $mset = array_values(array_unique(array_filter(array_map('strval', array_column($themes, 'media_type')))));
            foreach (['photo', 'video', 'music'] as $mk) {
                if (in_array($mk, $mset, true)) $opts['media'][] = ['id' => $mk, 'name' => $mediaNames[$mk]];
            }
        }
        return $opts;
    }

    /** 取分类及其全部启用子分类ID（photo_category 栈式展开，与编辑器 selectaitpl 同口径） */
    private function getCateIds($cateId)
    {
        $cateId = intval($cateId);
        $ids = [];
        if ($cateId > 0) {
            $ids[] = $cateId;
            $pidMap = Db::name('photo_category')->where('aid', $this['aid'])->where('status', 1)->column('pid', 'id');
            $stack = [$cateId];
            while ($stack) {
                $pid = array_pop($stack);
                foreach ($pidMap as $cid => $cpid) {
                    if ($cpid == $pid && !in_array($cid, $ids)) {
                        $ids[] = $cid;
                        $stack[] = $cid;
                    }
                }
            }
        }
        return $ids;
    }
}
