<?php
// +----------------------------------------------------------------------
// | 创作应用 · 形象分析改造（analysis）公共逻辑
// +----------------------------------------------------------------------
// | 职责：应用配置读取（ddwx_photo_app.settings，含默认值兜底）、
// |       视觉大模型分析提示词组装、回包 JSON 解析与消毒、
// |       风格模板 prompt 占位变量渲染（{gender}{face}{hair}{makeup}{outfit}{colors}）。
// | 约束：零侵入新增；查询全部带 aid；对大模型输出一律消毒后使用（防提示注入/超长）。
// +----------------------------------------------------------------------
namespace app\common;

use think\facade\Db;

class PhotoAppAnalysis
{
    /** 应用标识 */
    const CODE = 'analysis';

    /** settings 默认值（与建表种子一致） */
    public static $defaults = [
        'price' => 19.90,
        'free_daily_limit' => 10,
        'vision_model_id' => '',
        'styles' => [],
    ];

    /** 前台展示的 7 张方案卡对应的结果键（顺序即阅读动线） */
    public static $resultKeys = ['summary', 'temperament', 'hair', 'makeup', 'outfit', 'photo_tips', 'avoid'];

    /**
     * 读取应用行 + 合并默认配置
     * @return array|null ['id','name','subtitle','description','cover','status','settings'=>array]
     */
    public static function getApp($aid)
    {
        $row = Db::name('photo_app')->where('aid', $aid)->where('code', self::CODE)->where('isdel', 0)->find();
        if (!$row) return null;
        $settings = json_decode((string)$row['settings'], true);
        if (!is_array($settings)) $settings = [];
        $settings += self::$defaults;
        $settings['price'] = max(0, floatval($settings['price']));
        $settings['free_daily_limit'] = max(1, intval($settings['free_daily_limit']));
        $row['settings'] = $settings;
        return $row;
    }

    /**
     * 风格清单（settings.styles 与 photo_template 行合并，含封面/工作流；按 sort desc）
     * @return array [['template_id','name','desc','sort','cover','workflow_id','params'],..]
     */
    public static function getStyles($aid)
    {
        $app = self::getApp($aid);
        if (!$app || !is_array($app['settings']['styles']) || !$app['settings']['styles']) return [];
        $ids = [];
        $meta = [];
        foreach ($app['settings']['styles'] as $s) {
            $tid = intval(isset($s['template_id']) ? $s['template_id'] : 0);
            if ($tid <= 0) continue;
            $ids[] = $tid;
            $meta[$tid] = $s;
        }
        if (!$ids) return [];
        $rows = Db::name('photo_template')->where('aid', $aid)->where('id', 'in', $ids)->select()->toArray();
        $out = [];
        foreach ($rows as $t) {
            $tid = intval($t['id']);
            $params = json_decode((string)$t['params_map'], true);
            $out[] = [
                'template_id' => $tid,
                'name' => isset($meta[$tid]['name']) && (string)$meta[$tid]['name'] !== '' ? $meta[$tid]['name'] : $t['name'],
                'desc' => isset($meta[$tid]['desc']) ? (string)$meta[$tid]['desc'] : '',
                'sort' => intval(isset($meta[$tid]['sort']) ? $meta[$tid]['sort'] : $t['sort']),
                'cover' => $t['cover'] !== '' ? (preg_match('#^https?://#', $t['cover']) ? $t['cover'] : PRE_URL . '/' . ltrim($t['cover'], '/')) : '',
                'workflow_id' => $t['workflow_id'],
                'params' => is_array($params) ? $params : [],
            ];
        }
        usort($out, function ($a, $b) { return $b['sort'] - $a['sort']; });
        return $out;
    }

    /**
     * 视觉大模型分析指令：要求仅输出规定 JSON（维度与前台 7 卡 + prompt 变量对齐）
     * @param array $faceMeta sidecar 客观指标（gender/age/age_group/smile）
     */
    public static function visionPrompt($faceMeta)
    {
        $gender = (isset($faceMeta['gender']) && $faceMeta['gender'] === 'male') ? '男性'
            : ((isset($faceMeta['gender']) && $faceMeta['gender'] === 'female') ? '女性' : '性别不详');
        $age = intval(isset($faceMeta['age']) ? $faceMeta['age'] : 0);
        $ageText = $age > 0 ? $age . '岁左右' : '年龄段不详';
        return '你是一位专业、友善的形象顾问。请分析这张自拍人像的形象特征，'
            . '参考客观信息：' . $gender . '，' . $ageText . '（如与照片明显不符请以照片为准）。'
            . "仅输出一个 JSON 对象，不要输出任何其他文字或 markdown 代码块，结构如下：\n"
            . "{\n"
            . '  "face_shape": "脸型，从 椭圆/偏方/偏圆/心形/长形 中选一个并可用\'偏\'修饰",\n'
            . '  "proportion": "五官比例与面部留白的一句话定性（不出现数值）",\n'
            . '  "skin": "肤色冷暖与肤质的一句话",\n'
            . '  "temperament": {"main": "主气质，从 清冷/知性/甜美/英气/亲和/酷飒 中选", "alt": "备选气质一个"},\n'
            . '  "hair": {"recommend": ["推荐发型2-3款，具体可执行"], "avoid": ["发型回避1-2款，附一句原因"]},\n'
            . '  "makeup": ["妆容重点3条，写怎么做"],\n'
            . '  "outfit": {"palette": "冷调/暖调/中性", "colors": ["3个具体推荐色"], "items": ["3个单品方向"]},\n'
            . '  "scenes": ["适合场景，从 职场/校园/约会/正式场合/日常 中选2-3个"],\n'
            . '  "photo_tips": ["拍摄建议2条，如角度/光线"],\n'
            . '  "retouch": ["修图方向2条，轻改动表述"],\n'
            . '  "avoid": ["避免事项不超过3条，写\'避免×××\'"],\n'
            . '  "summary": "60字以内的形象诊断摘要，口语化、中性友善",\n'
            . '  "recommend_style": "从 自然通勤版/轻法式版/清冷高级版/元气校园版/职场形象版 中选最适合主气质的一个"\n'
            . "}\n"
            . '要求：所有建议面向真实可执行，不使用专业术语堆砌，不使用贬损或容貌焦虑表述；'
            . '所有字符串值内不要出现英文双引号。';
    }

    /**
     * 解析并消毒大模型回包（容忍 markdown 围栏与前后杂质）
     * @return array ['ok'=>bool,'data'=>array|null,'error'=>string]
     */
    public static function parseVision($text)
    {
        $text = trim((string)$text);
        if ($text === '') return ['ok' => false, 'data' => null, 'error' => 'empty response'];
        // 提取首个 {...} JSON 体（去 markdown ``` 围栏干扰）
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end <= $start) return ['ok' => false, 'data' => null, 'error' => 'no json'];
        $data = json_decode(substr($text, $start, $end - $start + 1), true);
        if (!is_array($data) || !isset($data['face_shape']) || !isset($data['summary'])) {
            return ['ok' => false, 'data' => null, 'error' => 'bad schema'];
        }
        return ['ok' => true, 'data' => self::sanitizeResult($data), 'error' => ''];
    }

    /** 逐字段消毒：字符串限长、剥花括号（防占位变量注入），数组逐项消毒 */
    private static function sanitizeResult($data)
    {
        $str = function ($v, $max = 120) {
            $s = preg_replace('/[{}<>]/u', '', trim((string)$v));
            return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
        };
        $arr = function ($v, $max = 5) use ($str) {
            if (!is_array($v)) return [];
            $out = [];
            foreach (array_slice($v, 0, $max) as $item) {
                $s = $str($item, 80);
                if ($s !== '') $out[] = $s;
            }
            return $out;
        };
        $clean = [
            'face_shape' => $str(isset($data['face_shape']) ? $data['face_shape'] : '', 40),
            'proportion' => $str(isset($data['proportion']) ? $data['proportion'] : '', 80),
            'skin' => $str(isset($data['skin']) ? $data['skin'] : '', 80),
            'temperament' => [
                'main' => $str(isset($data['temperament']['main']) ? $data['temperament']['main'] : '', 20),
                'alt' => $str(isset($data['temperament']['alt']) ? $data['temperament']['alt'] : '', 20),
            ],
            'hair' => [
                'recommend' => $arr(isset($data['hair']['recommend']) ? $data['hair']['recommend'] : null),
                'avoid' => $arr(isset($data['hair']['avoid']) ? $data['hair']['avoid'] : null),
            ],
            'makeup' => $arr(isset($data['makeup']) ? $data['makeup'] : null),
            'outfit' => [
                'palette' => $str(isset($data['outfit']['palette']) ? $data['outfit']['palette'] : '', 20),
                'colors' => $arr(isset($data['outfit']['colors']) ? $data['outfit']['colors'] : null, 6),
                'items' => $arr(isset($data['outfit']['items']) ? $data['outfit']['items'] : null),
            ],
            'scenes' => $arr(isset($data['scenes']) ? $data['scenes'] : null),
            'photo_tips' => $arr(isset($data['photo_tips']) ? $data['photo_tips'] : null),
            'retouch' => $arr(isset($data['retouch']) ? $data['retouch'] : null),
            'avoid' => $arr(isset($data['avoid']) ? $data['avoid'] : null),
            'summary' => $str(isset($data['summary']) ? $data['summary'] : '', 160),
            'recommend_style' => $str(isset($data['recommend_style']) ? $data['recommend_style'] : '', 30),
        ];
        return $clean;
    }

    /**
     * 渲染风格模板 prompt 占位变量（缺失维度以中性描述兜底，不留裸占位符）
     */
    public static function renderPrompt($tpl, $result, $faceMeta)
    {
        $gender = (isset($faceMeta['gender']) && $faceMeta['gender'] === 'male') ? '男性'
            : ((isset($faceMeta['gender']) && $faceMeta['gender'] === 'female') ? '女性' : '人物');
        $hair = [];
        foreach ((array)(isset($result['hair']['recommend']) ? $result['hair']['recommend'] : []) as $h) $hair[] = $h;
        $map = [
            '{gender}' => $gender,
            '{face}' => (string)(isset($result['face_shape']) && $result['face_shape'] !== '' ? $result['face_shape'] : '本人脸型'),
            '{hair}' => $hair ? implode('、', $hair) : '贴合脸型的发型',
            '{makeup}' => !empty($result['makeup']) ? implode('；', $result['makeup']) : '干净自然的日常妆',
            '{outfit}' => !empty($result['outfit']['items']) ? implode('、', $result['outfit']['items']) : '简约得体的服装',
            '{colors}' => !empty($result['outfit']['colors']) ? implode('、', $result['outfit']['colors']) : '协调柔和的色调',
        ];
        return strtr((string)$tpl, $map);
    }

    /**
     * 推荐版本名归一：大模型输出可能带「形象分析改造·」前缀或空格，按后缀匹配风格名
     * @return int 命中的 template_id，未命中 0
     */
    public static function matchRecommendStyle($recommend, $styles)
    {
        $recommend = trim((string)$recommend);
        if ($recommend === '') return 0;
        foreach ($styles as $s) {
            $name = (string)$s['name'];
            if ($name === $recommend || mb_substr($name, -mb_strlen($recommend)) === $recommend || mb_substr($recommend, -mb_strlen($name)) === $name) {
                return intval($s['template_id']);
            }
        }
        // 关键词兜底：自然通勤/轻法式/清冷/元气/职场
        $keys = ['自然通勤' => '通勤', '轻法式' => '法式', '清冷' => '清冷', '元气' => '元气', '职场' => '职场'];
        foreach ($styles as $s) {
            foreach ($keys as $kw => $needle) {
                if (mb_strpos((string)$s['name'], $needle) !== false && mb_strpos($recommend, $kw) !== false) return intval($s['template_id']);
            }
        }
        return 0;
    }
}
