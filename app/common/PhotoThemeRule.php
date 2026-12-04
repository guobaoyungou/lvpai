<?php
// +----------------------------------------------------------------------
// | AI照相馆 · 主题侧自动匹配（纯文本规则，不依赖封面图）
// +----------------------------------------------------------------------
// | 场景：后台「创作→主题模板」的适合标签与创作分类批量校正、编辑页
// |       「自动匹配」按钮、新建保存时的服务端兜底。
// | 与 PhotoAiTag 的分工：PhotoAiTag 面向「一张封面图」的识别（人脸→标签、
// |       名称/CLIP→分类），主题通常没有自己的封面图（封面取关联模板），
// |       故主题侧只用文本规则 + 关联模板聚合投票，不调用任何 sidecar。
// | 标签判定顺序：① 主题名关键词规则 →（证件照/形象照等单人品类直接止于 0）
// |       → ② 关联模板 tag 多数票（人脸实测，比文案可靠）→ ③ 主题说明关键词
// |       → ④ 保持 0（不限）。
// |       主题名优先于说明：说明是营销文案，容易带出「结婚登记/亲子」这类
// |       与人群无关的词（如主题「证件照」）。
// | 分类判定顺序：① 文本含分类树节点（叶子名→层级名→别名表，每层先看主题名
// |       再看说明；别名表只对无挂载的主题看说明）→ ② 命中节点过粗而现有挂载
// |       有其子孙时沿用该子孙 → ③ 保留现有挂载中最深节点
// |       → ④ 关联模板 cate 多数票 → ⑤ 空。
// |       候选节点限定在现有挂载所属的一级栏目内（「创作设计」栏目下也有
// |       「平面设计」这类叶子，不应撞上「形象照」下的同名职业主题）。
// |       之所以把「模板票」排在最后：578 个写真模板的 cate_id 是按老字段
// |       category=guofeng 兜底映射的粗粒度值（465 个全在「中式国风」），
// |       直接投票会把主题系列覆盖成「中式国风」，属于反向污染。
// | 挂载形态：命中节点 + 其祖先链，但剔除一级根节点，保持既有「二级+三级」双挂
// |       范式（PhotoBatch 按二级集合解析系列分组、AitplComponent 筛选按二级精确匹配）。
// +----------------------------------------------------------------------
namespace app\common;

use think\facade\Db;

class PhotoThemeRule
{
    /** 适合标签名称规则（有序：先同辈/家庭组合，再单人性别，避免宽泛词抢命中） */
    public static $tagRules = [
        '情侣'   => '情侣|恋人|婚纱|结婚|婚礼|结发|龙凤褂|拜堂|喜嫁|喜堂|红盖头|花轿|敬茶|求婚|告白|领证|订婚|接亲|迎亲|蜜月|官宣|双人写真',
        '全家福' => '全家福|合家|一家|团圆|亲子|祖孙|三代|长辈|父母|爸妈|全家',
        '闺蜜'   => '闺蜜|姐妹|姊妹|双生',
        '兄弟'   => '兄弟|哥们',
        '男宝'   => '男宝|男娃|小王子',
        '女宝'   => '女宝|女娃|小公主',
        '男士'   => '男士|先生|型男|霸总|熟男|男性|绅士|职场男',
        '女士'   => '女士|女神|小姐|御姐|少女|女性|辣妹|公主|名媛|妈妈|孕妈|轻熟女',
    ];
    /** 分类别名表（触发词→节点名，长词优先；与 PhotoAiTag::$cateAlias 同思路，主题侧额外补充） */
    private static $cateAlias = [
        '证件照' => '证件照', '证件' => '证件照',
        '形象照' => '形象照', '职业照' => '形象照', '职场' => '形象照',
        '明制汉服' => '明制汉服', '唐制' => '唐制古风', '宋制' => '宋制清雅', '戏曲' => '戏曲国风',
        '龙凤褂' => '传统喜嫁', '拜堂' => '传统喜嫁', '红盖头' => '传统喜嫁', '盖头' => '传统喜嫁',
        '花轿' => '传统喜嫁', '结发' => '传统喜嫁', '敬茶' => '传统喜嫁', '喜堂' => '传统喜嫁',
        '喜嫁' => '传统喜嫁', '婚嫁' => '传统喜嫁', '中式婚礼' => '传统喜嫁',
        '宠物' => '宠物陪伴', '猫狗' => '宠物陪伴', '萌宠' => '宠物陪伴',
        '汉服' => '中式国风', '古装' => '中式国风', '国风' => '中式国风', '古风' => '中式国风',
        '中式' => '中式国风', '华服' => '中式国风', '苗疆' => '异域民族风', '民族风' => '异域民族风',
        '婚纱' => '西式浪漫', '西式' => '西式浪漫', '教堂' => '西式浪漫',
        '旗袍' => '民国风', '民国' => '民国风', '港风' => '港风复古',
        '胶片' => '胶片复古', '怀旧' => '怀旧年代', '复古' => '复古怀旧', '老街' => '港风复古',
        '赛博' => '赛博未来风', '霓虹' => '赛博未来风', '机车' => '酷飒工装/机车风',
        '多巴胺' => '多巴胺色彩', '情绪' => '暗黑情绪风', '杂志' => '杂志时尚大片',
        '生日' => '生日梦幻主题', '童话' => '迪士尼童话', '仙境' => '梦幻仙境', '精灵' => '精灵森灵',
        '森系' => '森系清新', '海边' => '海景海边', '海景' => '海景海边', '草原' => '草原山野',
        '花海' => '花海主题', '樱花' => '花海主题', '湖边' => '湖边湿地', '街拍' => '城市街拍',
        '校园' => '日系校园', '日系' => '日系居家', '居家' => '日系居家', '卧室' => '纯欲轻私房',
        '私房' => '纯欲轻私房', '旅拍' => '旅拍目的地短片',
        '儿童' => '写真', '宝宝' => '写真', '亲子' => '写真',
    ];
    /** 参与匹配的节点名最短长度（单字节点名易误命中，跳过） */
    private static $minNameLen = 2;
    /** 单人品类（二级节点名）：这类主题只做单人照，不参与人群标签判定 */
    private static $soloCates = ['证件照', '形象照'];
    /** 分类最多命中节点数（防长说明文本命中十几个节点） */
    private static $maxCateHits = 3;
    /** 模板票占比阈值 */
    private static $tplTagMinRatio = 0.4;
    private static $tplCateMinRatio = 0.34;

    /**
     * 主题自动匹配入口
     * @param  int    $aid         租户ID
     * @param  string $name        主题名称
     * @param  string $description 主题说明
     * @param  array  $ctx         ['current'=>现有分类ID, 'tags'=>模板标签票, 'cates'=>模板分类票]
     * @return array ['tag'=>[...], 'category'=>[...]]
     */
    public static function match($aid, $name, $description = '', $ctx = [])
    {
        $aid = intval($aid);
        $nameText = trim((string)$name);
        $fullText = $nameText . ' ' . trim((string)$description);
        $current = isset($ctx['current']) && is_array($ctx['current']) ? array_map('intval', $ctx['current']) : [];
        $tagVotes = isset($ctx['tags']) && is_array($ctx['tags']) ? $ctx['tags'] : [];
        $cateVotes = isset($ctx['cates']) && is_array($ctx['cates']) ? $ctx['cates'] : [];
        // 先定分类再定标签：证件照/形象照是单人品类，不能因为说明里出现
        // 「结婚登记/亲子」这类描述词就被打成情侣、全家福（如主题「证件照」）。
        $category = self::matchCategory($aid, $nameText, $fullText, $current, $cateVotes);
        $cateIds = intval($category['status']) === 1 ? $category['ids'] : [];
        return [
            'tag' => self::matchTag($aid, $nameText, $fullText, $tagVotes, self::isSoloCate($aid, $cateIds)),
            'category' => $category,
        ];
    }

    /**
     * 适合标签：主题名规则 →（单人品类直接不限）→ 模板票 → 说明规则 → 不限
     * 先主题名后说明：主题名是最强信号，说明里的宽泛词容易误抢（如「证件照」
     * 说明里的「结婚登记」会把标签打成情侣）。
     * @param  bool $solo 是否证件照/形象照类单人主题，true 时只看主题名、不看投票与说明
     * @return array ['status'=>0|1,'tag_id'=>int,'tag_name'=>string,'source'=>'name'|'template'|'none']
     */
    public static function matchTag($aid, $nameText, $fullText = null, $tagVotes = [], $solo = false)
    {
        if ($fullText === null) $fullText = $nameText;
        $valid = [];
        foreach (Db::name('photo_tag')->where('aid', $aid)->where('status', 1)->column('name', 'id') as $id => $nm) {
            $valid[trim((string)$nm)] = intval($id);
        }
        if (!$valid) return self::tagNone();
        $hit = self::tagByName($nameText, $valid);
        if ($hit) return $hit;
        // 单人品类：主题名没写人群就保持「不限」，不因封面样本偏女性而锁死标签
        if ($solo) return self::tagNone();
        $total = array_sum($tagVotes);
        if ($total > 0) {
            arsort($tagVotes);
            $bestId = intval(key($tagVotes));
            if ($bestId > 0 && $tagVotes[$bestId] / $total >= self::$tplTagMinRatio) {
                $row = Db::name('photo_tag')->where('aid', $aid)->where('id', $bestId)->find();
                if ($row) {
                    return ['status' => 1, 'tag_id' => $bestId, 'tag_name' => trim((string)$row['name']), 'source' => 'template'];
                }
            }
        }
        if ($fullText !== $nameText) {
            $hit = self::tagByName($fullText, $valid);
            if ($hit) return $hit;
        }
        return self::tagNone();
    }

    /** 标签关键词规则匹配（按 $tagRules 有序，首个命中即返回） */
    private static function tagByName($text, $valid)
    {
        if ($text === '' || $text === null) return null;
        foreach (self::$tagRules as $tagName => $regex) {
            if (!isset($valid[$tagName])) continue;
            if (@preg_match('/' . $regex . '/u', $text)) {
                return ['status' => 1, 'tag_id' => $valid[$tagName], 'tag_name' => $tagName, 'source' => 'name'];
            }
        }
        return null;
    }

    /** 挂载链是否落在证件照/形象照这类单人品类下 */
    private static function isSoloCate($aid, $cateIds)
    {
        if (!$cateIds) return false;
        $tree = self::cateTree($aid);
        foreach ($cateIds as $id) {
            if (isset($tree['nodes'][$id]) && in_array($tree['nodes'][$id], self::$soloCates, true)) return true;
        }
        return false;
    }

    private static function tagNone()
    {
        return ['status' => 0, 'tag_id' => 0, 'tag_name' => '', 'source' => 'none'];
    }

    /**
     * 创作分类：名称命中（叶子→层级→别名，主题名优先于说明）
     *   → 同子树内保留现有更深挂载 → 保留现有最深节点 → 模板票 → 空
     * @return array ['status'=>0|1,'ids'=>[int],'names'=>[string],'source'=>'name'|'keep'|'template'|'none','hits'=>[['id','name','layer']]]
     */
    public static function matchCategory($aid, $nameText, $fullText = null, $current = [], $cateVotes = [])
    {
        if ($fullText === null) $fullText = $nameText;
        $tree = self::cateTree($aid);
        $none = ['status' => 0, 'ids' => [], 'names' => [], 'source' => 'none', 'hits' => []];
        if (!count($tree['nodes'])) return $none;
        $curRoots = self::currentRoots($tree, $current);
        // 别名表是粗粒度推断，只给「尚未挂载」的主题看说明文本；已挂主题只认主题名里的触发词
        $hits = self::nameHits($tree, $nameText, $fullText, $curRoots ? $curRoots : null, !$curRoots);
        $source = 'name';
        // ④ 名称只命中到较粗节点（如「中式国风」），而现有挂载里有它的子孙（如「戏曲国风」）
        //     时，沿用那个更深的现有节点：系列名正确但粒度不够，不应把已有精确挂载抹平。
        if ($hits && $current) {
            $deeper = self::deeperCurrent($tree, $hits, $current);
            if ($deeper) $hits = $deeper;
        }
        // ⑤ 名称完全未命中：保留现有挂载中最深的节点（deep 越大越具体）
        if (!$hits && $current) {
            $best = 0; $bestDeep = -1;
            foreach ($current as $id) {
                if (!isset($tree['depth'][$id])) continue;
                if ($tree['depth'][$id] > $bestDeep) { $bestDeep = $tree['depth'][$id]; $best = intval($id); }
            }
            if ($best > 0) {
                $hits[] = ['id' => $best, 'name' => $tree['nodes'][$best], 'layer' => 'keep'];
                $source = 'keep';
            }
        }
        // ⑥ 关联模板分类多数票（需过占比）
        if (!$hits && $cateVotes) {
            $total = array_sum($cateVotes);
            if ($total > 0) {
                arsort($cateVotes);
                $bestId = intval(key($cateVotes));
                if ($bestId > 0 && isset($tree['nodes'][$bestId]) && $cateVotes[$bestId] / $total >= self::$tplCateMinRatio) {
                    $hits[] = ['id' => $bestId, 'name' => $tree['nodes'][$bestId], 'layer' => 'template'];
                    $source = 'template';
                }
            }
        }
        if (!$hits) return $none;
        // 命中节点 → 祖先链（剔除一级根节点），去重
        $ids = []; $detail = [];
        foreach ($hits as $h) {
            foreach (self::mountChain($tree, $h['id']) as $cid) {
                if (!in_array($cid, $ids, true)) $ids[] = $cid;
            }
            $detail[] = $h;
        }
        $names = [];
        foreach ($ids as $id) $names[] = $tree['nodes'][$id];
        return ['status' => 1, 'ids' => $ids, 'names' => $names, 'source' => $source, 'hits' => $detail];
    }

    /**
     * 文本→分类节点：叶子名 → 层级名 → 别名表，每一层都先扫主题名再扫全文
     * （主题名短而精准，说明文本容易带出「国风/复古」这类宽泛词）
     * @param  array|null $roots 限定只在哪些一级栏目内匹配；null=全树
     * @param  bool  $allowDescAlias 别名表是否允许从全文（含主题说明）命中
     */
    private static function nameHits($tree, $nameText, $fullText, $roots = null, $allowDescAlias = true)
    {
        $hits = []; $seen = [];
        $allow = function ($id) use ($tree, $roots) {
            if ($roots === null) return true;
            return isset($tree['root'][$id]) && in_array($tree['root'][$id], $roots, true);
        };
        $pick = function ($hay, $order, $layer) use (&$hits, &$seen, $tree, &$allow) {
            foreach ($order as $id) {
                $nm = $tree['nodes'][$id];
                if (isset($seen[$id]) || !$allow($id) || mb_strpos($hay, $nm) === false) continue;
                $seen[$id] = true;
                $hits[] = ['id' => $id, 'name' => $nm, 'layer' => $layer];
                if (count($hits) >= self::$maxCateHits) return;
            }
        };
        foreach ([$tree['leafOrder'], $tree['levelOrder']] as $oi => $order) {
            $layer = $oi === 0 ? 'leaf' : 'level';
            $pick($nameText, $order, $layer);
            if (!count($hits) && $fullText !== $nameText) $pick($fullText, $order, $layer);
            if ($hits) return $hits;
        }
        // 别名表：命中一个即止（长词优先，表已按精确→宽泛排序）
        $haystacks = $allowDescAlias ? [$nameText, $fullText] : [$nameText];
        foreach ($haystacks as $hay) {
            if ($hay === '' || $hay === null) continue;
            foreach (self::$cateAlias as $kw => $nodeName) {
                if (mb_strpos($hay, $kw) === false) continue;
                foreach ($tree['nodes'] as $id => $nm) {
                    if ($nm !== $nodeName || !$allow($id)) continue;
                    if (isset($seen[$id])) break;
                    $seen[$id] = true;
                    $hits[] = ['id' => $id, 'name' => $nm, 'layer' => 'alias'];
                    break;
                }
                if ($hits) return $hits;
            }
        }
        return $hits;
    }

    /**
     * 现有挂载所在的一级栏目集合（同名节点在多个栏目下时用它们隔离，
     * 如「平面设计师形象照」不应撞上「创作设计」栏目里的叶子「平面设计」）。
     * 无现有挂载返回空数组，调用方传 null 做全树匹配。
     */
    private static function currentRoots($tree, $current)
    {
        $roots = [];
        foreach ((array)$current as $id) {
            $id = intval($id);
            if (isset($tree['root'][$id]) && !in_array($tree['root'][$id], $roots, true)) $roots[] = $tree['root'][$id];
        }
        return $roots;
    }

    /** 现有挂载中是否存在命中节点的严格子孙，有则取其中最深的若干个（保留精确度） */
    private static function deeperCurrent($tree, $hits, $current)
    {
        $out = []; $used = [];
        foreach ($hits as $h) {
            $best = 0; $bestDeep = intval(isset($tree['depth'][$h['id']]) ? $tree['depth'][$h['id']] : 0);
            foreach ($current as $cid) {
                $cid = intval($cid);
                if ($cid === intval($h['id']) || isset($used[$cid])) continue;
                if (!isset($tree['depth'][$cid])) continue;
                if (!self::isAncestor($tree, intval($h['id']), $cid)) continue;
                if ($tree['depth'][$cid] > $bestDeep) { $bestDeep = $tree['depth'][$cid]; $best = $cid; }
            }
            if ($best > 0) {
                $used[$best] = true;
                $out[] = ['id' => $best, 'name' => $tree['nodes'][$best], 'layer' => 'keep'];
            } else {
                $out[] = $h;
            }
        }
        return $out;
    }

    /** $ancestor 是否为 $id 的祖先（沿 pid 链上溯，最多 5 层） */
    private static function isAncestor($tree, $ancestor, $id)
    {
        $cur = intval($id); $guard = 0;
        while ($cur > 0 && $guard++ < 5) {
            $pid = isset($tree['pid'][$cur]) ? intval($tree['pid'][$cur]) : 0;
            if ($pid === $ancestor) return true;
            $cur = $pid;
        }
        return false;
    }

    /**
     * 主题关联模板的标签/分类投票：['tags'=>[tag_id=>票数], 'cates'=>[cate_id=>票数]]
     */
    public static function templateVotes($aid, $themeId)
    {
        $out = ['tags' => [], 'cates' => []];
        $rows = Db::name('photo_theme_template')->alias('rel')
            ->join('photo_template tpl', 'tpl.id=rel.template_id')
            ->where('rel.aid', $aid)->where('rel.theme_id', intval($themeId))
            ->field('tpl.tag_id,tpl.cate_id')->select()->toArray();
        foreach ($rows as $r) {
            $t = intval($r['tag_id']); $c = intval($r['cate_id']);
            if ($t > 0) $out['tags'][$t] = isset($out['tags'][$t]) ? $out['tags'][$t] + 1 : 1;
            if ($c > 0) $out['cates'][$c] = isset($out['cates'][$c]) ? $out['cates'][$c] + 1 : 1;
        }
        return $out;
    }

    /** 分类树缓存（单次请求内复用）：nodes/leafOrder/levelOrder/depth/pid */
    private static $treeCache = [];
    private static function cateTree($aid)
    {
        $aid = intval($aid);
        if (isset(self::$treeCache[$aid])) return self::$treeCache[$aid];
        $rows = Db::name('photo_category')->where('aid', $aid)->field('id,pid,name')->order('sort desc,id asc')->select()->toArray();
        $pidSet = []; $depth = []; $pidMap = []; $nameMap = []; $rootMap = [];
        foreach ($rows as $r) { $pidSet[intval($r['pid'])] = true; $pidMap[intval($r['id'])] = intval($r['pid']); }
        foreach ($rows as $r) {
            $nm = trim((string)$r['name']);
            if ($nm === '' || mb_strlen($nm) < self::$minNameLen) continue;
            $id = intval($r['id']);
            $nameMap[$id] = $nm;
            $depth[$id] = self::nodeDepth($pidMap, $id);
            $rootMap[$id] = self::nodeRoot($pidMap, $id);
        }
        $leafOrder = []; $levelOrder = [];
        // 深度大者优先（三级→二级→一级），同深度按 sort desc,id asc（rows 原序）
        $ids = array_keys($nameMap);
        usort($ids, function ($a, $b) use ($depth) { return $depth[$b] <=> $depth[$a]; });
        foreach ($ids as $id) {
            if (isset($pidSet[$id])) $levelOrder[] = $id; else $leafOrder[] = $id;
        }
        return self::$treeCache[$aid] = ['nodes' => $nameMap, 'pid' => $pidMap, 'depth' => $depth, 'root' => $rootMap, 'leafOrder' => $leafOrder, 'levelOrder' => $levelOrder];
    }

    /** 节点所属一级栏目 id（自身即一级时返回自身） */
    private static function nodeRoot($pidMap, $id)
    {
        $cur = intval($id); $guard = 0;
        while (isset($pidMap[$cur]) && intval($pidMap[$cur]) > 0 && $guard++ < 5) {
            $cur = intval($pidMap[$cur]);
        }
        return $cur;
    }

    /** pid 链深度：一级=0、二级=1、三级=2 */
    private static function nodeDepth($pidMap, $id)
    {
        $deep = 0; $cur = $id; $seen = [];
        while (isset($pidMap[$cur]) && $pidMap[$cur] > 0 && !isset($seen[$cur])) {
            $seen[$cur] = true; $cur = $pidMap[$cur]; $deep++;
            if ($deep > 5) break;
        }
        return $deep;
    }

    /** 节点自身 + 祖先链，剔除一级根节点（保持「二级+三级」双挂范式） */
    private static function mountChain($tree, $id)
    {
        $chain = []; $cur = intval($id); $guard = 0;
        while ($cur > 0 && isset($tree['nodes'][$cur]) && $guard++ < 5) {
            $chain[] = $cur;
            $pid = isset($tree['pid'][$cur]) ? intval($tree['pid'][$cur]) : 0;
            if ($pid > 0 && isset($tree['pid'][$pid]) && intval($tree['pid'][$pid]) === 0) break; // 父为一级则不再上挂
            $cur = $pid;
        }
        return $chain;
    }
}
