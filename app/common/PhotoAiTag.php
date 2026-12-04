<?php
// +----------------------------------------------------------------------
// | AI照相馆 · 人脸识别自动打标（后台模板/主题编辑页辅助）
// +----------------------------------------------------------------------
// | 场景：编辑页上传封面（模板）/ 勾选关联模板（主题）后，调自拍模块人脸
// |       sidecar 分析样片 → 按人数/性别/年龄段映射「适合标签」→ 前端自动
// |       选中单选项（管理员可改）。服务不可用时 fail-closed 降级手动选。
// | 规则：1脸 男≤12男宝/女≤12女宝/其余男士女士；2脸 含儿童全家福/男女情侣/
// |       男男兄弟/女女闺蜜；≥3脸 含儿童或老人全家福，全男兄弟/全女闺蜜/
// |       混合全家福。
// | 匹配：标签按 name 精确匹配 ddwx_photo_tag（aid 隔离 + 仅启用），
// |       匹配不到返回 status=0 并提示识别结果，由管理员维护标签后手动选。
// | 三组：suggestAll 一图三识别——适合标签（人脸映射）+ 创作分类（Chinese-CLIP
// |       场景匹配，候选=分类树叶子名）+ 地域标签（同 CLIP，候选=地域树叶子名）；
// |       名称含叶子名时关键词兜底优先（确定性最高），CLIP Top1 需过阈值。
// | 注意：不调 FaceClient::checkEnabled（不依赖 selfie_module 灰度开关），
// |       仅要求该租户已配置 face_url；请求图片读自 upload/ 本地文件，不落盘。
// +----------------------------------------------------------------------
namespace app\common;

use think\facade\Db;

class PhotoAiTag
{
    /** 允许识别的图片扩展名（防任意文件读取） */
    private static $allowExt = ['jpg', 'jpeg', 'png', 'webp'];
    /** 单张识别图大小上限（8MB；实际素材中有 6MB+ 的 AI 生成封面） */
    private static $maxSize = 8388608;
    /** CLIP 场景匹配置信阈值：低于视为不可信（余弦分数普遍偏高，0.2 以下基本是噪声） */
    private static $clipMinScore = 0.2;
    /** 单次 /scene 请求候选上限（防极端大候选集拖垮 sidecar） */
    private static $clipMaxCandidates = 200;
    /** CLIP 图像匹配开关：默认关闭。实验证据（2026-12）：风格化人像封面 Top1 恒漂移至
     *  泛人像词（「纯欲轻私房」0.43+），证件照/宠物/古风均误判，且绝对分数无法区分
     *  正确与误判（正确 0.42 vs 误判 0.45）。自动匹配以名称语义为主，待更换视觉模型
     *  或候选精简后再启用（sidecar /scene 端点保留）。
     */
    private static $clipEnabled = false;
    /** 创作分类名称别名（触发词→节点名，按长词优先顺序；名称不含节点名时兜底） */
    private static $cateAlias = [
        '明制汉服' => '明制汉服', '唐制' => '唐制古风', '宋制' => '宋制清雅', '戏曲' => '戏曲国风',
        '证件照' => '证件照', '证件' => '证件照',
        '宠物' => '宠物陪伴', '猫狗' => '宠物陪伴', '萌宠' => '宠物陪伴',
        '喜嫁' => '传统喜嫁', '婚嫁' => '传统喜嫁',
        '龙凤褂' => '传统喜嫁', '拜堂' => '传统喜嫁', '红盖头' => '传统喜嫁', '盖头' => '传统喜嫁',
        '花轿' => '传统喜嫁', '结发' => '传统喜嫁', '敬茶' => '传统喜嫁', '喜堂' => '传统喜嫁',
        '汉服' => '中式国风', '古装' => '中式国风', '国风' => '中式国风', '古风' => '中式国风', '中式' => '中式国风', '华服' => '中式国风',
        '婚纱' => '西式浪漫', '西式' => '西式浪漫',
        '旗袍' => '民国风', '民国' => '民国风', '港风' => '港风复古',
        '胶片' => '胶片复古', '怀旧' => '怀旧年代', '复古' => '复古怀旧',
        '亲子' => '写真', '儿童' => '写真', '宝宝' => '写真', '写真' => '写真',
    ];

    /**
     * 由封面图识别人脸并映射适合标签（向后兼容入口，仅适合标签一组）
     * @param  int    $aid   租户ID
     * @param  string $image 封面相对路径或完整URL（upload/1/...）
     * @return array ['status'=>1,'tag_id'=>..,'tag_name'=>..] | ['status'=>0,'msg'=>..]
     */
    public static function suggest($aid, $image)
    {
        $aid = intval($aid);
        $b64 = self::readImage($image);
        if ($b64 === '') return ['status' => 0, 'msg' => '图片不存在或类型不支持'];
        return self::suggestTagByB64($aid, $b64);
    }

    /**
     * 一图三识别：适合标签（人脸映射）+ 创作分类（CLIP 场景匹配）+ 地域标签（CLIP 场景匹配）
     * 每组独立 fail-closed 互不影响；来源 source=face/clip/name（name=名称关键词命中，确定性最高）
     * @param  int    $aid   租户ID
     * @param  string $image 封面相对路径或完整URL（upload/1/...）
     * @param  string $name  模板/主题名称（关键词兜底匹配，可选）
     * @return array ['tag'=>..,'category'=>..,'location'=>..]
     *               每组 ['status'=>1,'tag_id'=>..,'tag_name'=>..,'source'=>..] | ['status'=>0,'msg'=>..]
     */
    public static function suggestAll($aid, $image, $name = '')
    {
        $aid = intval($aid);
        $b64 = self::readImage($image);
        $none = ['status' => 0, 'msg' => '图片不存在或类型不支持'];
        $out = ['tag' => $none, 'category' => $none, 'location' => $none];
        if ($b64 === '') return $out;
        $name = trim((string)$name);
        $out['tag'] = self::suggestTagByB64($aid, $b64);
        $out['category'] = self::suggestByClip($aid, $b64, 'category', $name);
        $out['location'] = self::suggestByClip($aid, $b64, 'location', $name);
        return $out;
    }

    /**
     * 适合标签识别（人脸分析 → 规则映射 → photo_tag 精确匹配）
     * @return array ['status'=>1,'tag_id'=>..,'tag_name'=>..,'source'=>'face'] | ['status'=>0,'msg'=>..]
     */
    private static function suggestTagByB64($aid, $b64)
    {
        $rs = \photo\FaceClient::analyze($aid, $b64);
        if (empty($rs['ok'])) return ['status' => 0, 'msg' => '人脸服务不可用，请手动选择标签'];
        $tagName = self::mapFaces(isset($rs['faces']) && is_array($rs['faces']) ? $rs['faces'] : []);
        if ($tagName === '') return ['status' => 0, 'msg' => '未识别到人脸，请手动选择标签'];
        $tag = Db::name('photo_tag')->where('aid', $aid)->where('status', 1)->where('name', $tagName)->find();
        if (!$tag) return ['status' => 0, 'msg' => '识别为「' . $tagName . '」，但该标签未启用或不存在，请手动选择'];
        return ['status' => 1, 'tag_id' => intval($tag['id']), 'tag_name' => $tagName, 'source' => 'face'];
    }

    /**
     * 封面路径归一化（与模板 save 归一化同规则）+ 安全校验 + 读文件转 base64
     */
    private static function readImage($image)
    {
        $image = trim((string)$image);
        if ($image === '') return '';
        $image = preg_replace('#^https?://[^/]+/#i', '', $image);
        $path = ltrim($image, '/');
        // 只允许读 upload/ 目录内文件，禁止目录穿越
        if (strpos($path, 'upload/') !== 0 || strpos($path, '..') !== false) return '';
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, self::$allowExt, true)) return '';
        $file = (defined('ROOT_PATH') ? ROOT_PATH : '') . $path;
        if (!is_file($file)) return '';
        $size = filesize($file);
        if ($size <= 0 || $size > self::$maxSize) return '';
        $content = @file_get_contents($file);
        return $content === false ? '' : base64_encode($content);
    }

    /**
     * 人脸集合 → 标签名映射（0脸返回空串）
     * gender: male/female（sidecar buffalo_l 输出）；age 数值：≤12 儿童、≥56 老人
     */
    private static function mapFaces($faces)
    {
        $n = count($faces);
        if ($n === 0) return '';
        $male = 0; $child = 0; $senior = 0;
        foreach ($faces as $f) {
            if (!is_array($f)) continue;
            $gender = isset($f['gender']) ? $f['gender'] : '';
            $age = isset($f['age']) ? floatval($f['age']) : 0;
            if ($age > 0 && $age <= 12) $child++;
            if ($age >= 56) $senior++;
            if ($gender === 'male') $male++;
        }
        $female = $n - $male;
        if ($n === 1) {
            if ($child) return $male ? '男宝' : '女宝';
            return $male ? '男士' : '女士';
        }
        if ($n === 2) {
            // 一大一小映射不到同辈标签，按全家福处理
            if ($child) return '全家福';
            if ($male === 1 && $female === 1) return '情侣';
            if ($male === 2) return '兄弟';
            return '闺蜜';
        }
        // ≥3 人：含儿童或老人按全家福处理；否则全男兄弟/全女闺蜜/混合全家福
        if ($child || $senior) return '全家福';
        if ($male === 0 || $female === 0) return $male ? '兄弟' : '闺蜜';
        return '全家福';
    }

    /**
     * 名称语义匹配 + CLIP 场景匹配（创作分类/地域标签共用，默认仅名称语义）
     * 候选 = 树全部节点（叶子精确优先、层级名次之；与编辑页表单同库同条件，不过滤 status）。
     * 顺序：① 名称含叶子名 → ② 名称含层级名（如「中式国风」，管理员常作模板名前缀）
     *       → ③ 别名映射（仅分类）→ ④ CLIP Top1 过阈值（默认关闭，见 $clipEnabled 注释）。
     */
    private static function suggestByClip($aid, $b64, $type, $name = '')
    {
        $table = $type === 'category' ? 'photo_category' : 'photo_location';
        $label = $type === 'category' ? '创作分类' : '地域标签';
        $rows = Db::name($table)->where('aid', $aid)->order('sort desc,id asc')->select()->toArray();
        if (!count($rows)) return ['status' => 0, 'msg' => '暂无' . $label . '数据，请先维护'];
        $pids = [];
        foreach ($rows as $r) $pids[intval($r['pid'])] = 1;
        $leaves = []; $nodes = [];
        foreach ($rows as $r) {
            $id = intval($r['id']);
            $nm = trim((string)$r['name']);
            if ($nm === '' || mb_strlen($nm) < 2) continue;
            $nodes[$id] = $nm;
            if (!isset($pids[$id])) $leaves[$id] = $nm;
        }
        if (!count($nodes)) return ['status' => 0, 'msg' => '暂无可匹配的' . $label . '节点'];
        if ($name !== '') {
            // ① 名称含叶子名（最精确）
            foreach ($leaves as $id => $nm) {
                if (mb_strpos($name, $nm) !== false) {
                    return ['status' => 1, 'tag_id' => $id, 'tag_name' => $nm, 'source' => 'name'];
                }
            }
            // ② 名称含层级名
            foreach ($nodes as $id => $nm) {
                if (isset($leaves[$id])) continue;
                if (mb_strpos($name, $nm) !== false) {
                    return ['status' => 1, 'tag_id' => $id, 'tag_name' => $nm, 'source' => 'name'];
                }
            }
            // ③ 别名映射（仅创作分类；命中第一个触发词即止，避免长名多重命中漂移）
            if ($type === 'category') {
                foreach (self::$cateAlias as $kw => $nodeName) {
                    if (mb_strpos($name, $kw) === false) continue;
                    foreach ($nodes as $id => $nm) {
                        if ($nm === $nodeName) {
                            return ['status' => 1, 'tag_id' => $id, 'tag_name' => $nm, 'source' => 'name'];
                        }
                    }
                    break;
                }
            }
        }
        // ④ CLIP 零样本图文匹配（$clipEnabled=false 时跳过；候选=叶子）
        if (self::$clipEnabled) {
            $cands = [];
            foreach (array_slice($leaves, 0, self::$clipMaxCandidates, true) as $id => $nm) {
                $cands[] = ['id' => $id, 'text' => $nm];
            }
            $rs = \photo\FaceClient::scene($aid, $b64, $cands, 1);
            if (empty($rs['ok'])) return ['status' => 0, 'msg' => '场景识别服务不可用，请手动选择' . $label];
            $hit = isset($rs['hits'][0]) && is_array($rs['hits'][0]) ? $rs['hits'][0] : null;
            if ($hit && floatval($hit['score']) >= self::$clipMinScore && isset($leaves[intval($hit['id'])])) {
                return ['status' => 1, 'tag_id' => intval($hit['id']), 'tag_name' => $leaves[intval($hit['id'])], 'source' => 'clip'];
            }
        }
        return ['status' => 0, 'msg' => '未识别到明确的' . $label . '特征，请手动选择'];
    }
}
