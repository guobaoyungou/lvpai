<?php
// +----------------------------------------------------------------------
// | AI通用生成模块 — 服务商管理（每租户多服务商密钥）
// | 密钥页面掩码显示；保存留空=不修改；连接测试验证密钥有效性
// +----------------------------------------------------------------------
namespace app\controller\extend\ai;

use app\controller\Common;
use think\facade\View;
use think\facade\Db;

class AiProvider extends Common
{
    public function initialize()
    {
        parent::initialize();
        if (bid > 0) showmsg('无访问权限');
    }

    /** 密钥掩码：仅显示后4位 */
    private static function maskKey($key)
    {
        $key = (string)$key;
        if ($key === '') return '';
        return 'sk-****' . substr($key, -4);
    }

    /**
     * 服务商目录：直接解析 NodeTool 引擎自带 providerCatalog bundle（不重复造清单）
     * 返回 [code => ['code','name','description','env_key']]
     */
    public static function ntCatalog($aid)
    {
        $cacheKey = 'ot_nt_provider_catalog_v3_' . intval($aid);
        $cached = cache($cacheKey);
        if (is_array($cached) && $cached) return $cached;
        $cfg = \photo\NodeToolClient::getConfig($aid);
        $base = $cfg ? rtrim((string)$cfg['nodetool_url'], '/') : '';
        if ($base === '') return [];
        $fetch = function ($path) use ($base) {
            $ch = curl_init($base . $path);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn']]);
            $r = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return ($code == 200 && $r !== false) ? (string)$r : '';
        };
        $html = $fetch('/');
        $catFile = '';
        if (preg_match('/assets\/(providerCatalog-[A-Za-z0-9_-]+\.js)/', $html, $m)) {
            $catFile = $m[1];
        } elseif (preg_match('/assets\/(index-[A-Za-z0-9_-]+\.js)/', $html, $m)) {
            // 懒加载 chunk：主 bundle 内含 providerCatalog 引用
            $indexJs = $fetch('/assets/' . $m[1]);
            if (preg_match('/providerCatalog-[A-Za-z0-9_-]+\.js/', $indexJs, $m2)) $catFile = $m2[0];
        }
        if ($catFile === '') return [];
        $catJs = $fetch('/assets/' . $catFile);
        if ($catJs === '') return [];
        // providerId 枚举映射在 catJs import 的 src-*.js 中；图标 data-URI 变量在全部 import chunk 中
        $enumMap = [];
        $iconVars = [];
        $imports = [];
        if (preg_match_all('/\.\/([A-Za-z0-9_-]+\.js)/', $catJs, $sm)) $imports = array_unique($sm[1]);
        foreach ($imports as $sf) {
            $sjs = $fetch('/assets/' . $sf);
            if ($sjs === '') continue;
            if (preg_match_all('/([A-Z][A-Z0-9_]*):"([a-z0-9_]+)"/', $sjs, $em)) {
                foreach ($em[1] as $i => $const) $enumMap[$const] = $em[2][$i];
            }
            self::collectIconVars($sjs, $iconVars);
        }
        self::collectIconVars($catJs, $iconVars);
        // chunk 导出的图标路径（/assets/xxx.svg）
        $assetIcons = [];
        foreach ($imports as $sf) {
            $sjs = $fetch('/assets/' . $sf);
            if (preg_match_all('/([a-zA-Z_$][a-zA-Z0-9_$]*)="(\/assets\/[^"]+\.svg)"/', (string)$sjs, $am)) {
                foreach ($am[1] as $i => $vn) $assetIcons[$vn] = $am[2][$i];
            }
        }
        if (preg_match_all('/([a-zA-Z_$][a-zA-Z0-9_$]*)="(\/assets\/[^"]+\.svg)"/', $catJs, $am)) {
            foreach ($am[1] as $i => $vn) $assetIcons[$vn] = $am[2][$i];
        }
        // 图标变量可能经 import{X as Y} 重导出链：逐 chunk 解析别名到 data-URI
        $chunkAlias = [];
        foreach ($imports as $sf) {
            $sjs = $fetch('/assets/' . $sf);
            if ($sjs === '') continue;
            $local = [];
            self::collectIconVars($sjs, $local);
            if (preg_match_all('/([a-zA-Z_$][a-zA-Z0-9_$]*)\s*=\s*"(data:image\/[^"]+)"/', $sjs, $dm)) {
                foreach ($dm[1] as $i => $vn) $local[$vn] = $dm[2][$i];
            }
            $exp = [];
            if (preg_match('/export\{([^}]+)\}/', $sjs, $ex)) {
                foreach (explode(',', $ex[1]) as $pair) {
                    if (preg_match('/([a-zA-Z_$][a-zA-Z0-9_$]*)\s+as\s+([a-zA-Z_$][a-zA-Z0-9_$]*)/', trim($pair), $pp)) {
                        $exp[$pp[2]] = $pp[1];
                    }
                }
            }
            $chunkAlias[$sf] = ['local' => $local, 'exp' => $exp];
        }
        // catJs 的 import 别名映射：exportedName -> [chunk, localName]
        $catImport = [];
        if (preg_match_all('/import\{([^}]+)\}from"\.\/([A-Za-z0-9_-]+\.js)"/', $catJs, $im)) {
            foreach ($im[1] as $i => $list) {
                foreach (explode(',', $list) as $pair) {
                    if (preg_match('/([a-zA-Z_$][a-zA-Z0-9_$]*)\s+as\s+([a-zA-Z_$][a-zA-Z0-9_$]*)/', trim($pair), $pp)) {
                        $catImport[$pp[2]] = [$im[2][$i], $pp[1]];
                    }
                }
            }
        }
        $resolveIcon = function ($var) use ($chunkAlias, $catImport, $iconVars) {
            if (isset($iconVars[$var])) return $iconVars[$var];
            if (isset($catImport[$var])) {
                list($chunk, $expName) = $catImport[$var];
                if (isset($chunkAlias[$chunk])) {
                    $localName = isset($chunkAlias[$chunk]['exp'][$expName]) ? $chunkAlias[$chunk]['exp'][$expName] : $expName;
                    if (isset($chunkAlias[$chunk]['local'][$localName])) return $chunkAlias[$chunk]['local'][$localName];
                }
            }
            return '';
        };
        $catalog = [];
        // 条目头部匹配 + 窗口内取 icon/docsUrl/tag（兼容字段任意顺序，如 tag 插在 section 与 docsUrl 之间）
        $re = '/\{key:"([A-Z0-9_]+)",providerId:[a-zA-Z_$]+\.([A-Z0-9_]+),name:"([^"]*)",description:"([^"]*)",section:"([a-z_]+)"/';
        if (preg_match_all($re, $catJs, $cm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($cm as $e) {
                $code = isset($enumMap[$e[2][0]]) ? $enumMap[$e[2][0]] : strtolower($e[2][0]);
                $win = substr($catJs, $e[0][1], 600);
                $iconVar = preg_match('/,icon:([a-zA-Z_$][a-zA-Z0-9_$]*)/', $win, $im2) ? $im2[1] : '';
                $docs = preg_match('/,docsUrl:"([^"]*)"/', $win, $dm2) ? $dm2[1] : '';
                $tag = preg_match('/,tag:"([^"]*)"/', $win, $tm2) ? $tm2[1] : '';
                $icon = '';
                if ($iconVar !== '') {
                    $icon = $resolveIcon($iconVar);
                    if ($icon === '' && isset($assetIcons[$iconVar])) $icon = $base . $assetIcons[$iconVar];
                }
                $catalog[$code] = [
                    'code' => $code, 'name' => $e[3][0], 'description' => $e[4][0],
                    'section' => $e[5][0], 'docs' => $docs, 'tag' => $tag,
                    'icon' => $icon, 'env_key' => $e[1][0],
                ];
            }
        }
        if ($catalog) cache($cacheKey, $catalog, 3600);
        return $catalog;
    }

    /** 收集 chunk 中 data-URI 图标变量（var/逗号分隔赋值） */
    private static function collectIconVars($js, &$iconVars)
    {
        if (preg_match_all('/(?:var|,)\s*([a-zA-Z_$][a-zA-Z0-9_$]*)\s*=\s*"(data:image\/[^"]+)"/', (string)$js, $m)) {
            foreach ($m[1] as $i => $vn) $iconVars[$vn] = $m[2][$i];
        }
    }

    /** 分类中文标签（顺序即展示顺序） */
    public static function sectionLabels()
    {
        return [
            'popular' => '热门',
            'language' => '语言模型',
            'media' => '图像与视频',
            'gateways' => '聚合网关',
            'compute' => '算力平台',
            'search' => '搜索与嵌入',
            'advanced' => '高级',
        ];
    }

    /** 目录 AJAX：引擎清单（分类/图标/中文介绍）+ 本租户配置态（掩码） */
    public function catalog()
    {
        $cat = self::ntCatalog(aid);
        $conf = Db::name('ai_provider')->where('aid', aid)->column('api_key,status', 'code');
        $list = [];
        foreach ($cat as $code => $row) {
            $row['configured'] = isset($conf[$code]) && !empty($conf[$code]['api_key']) ? 1 : 0;
            $row['status'] = isset($conf[$code]) ? intval($conf[$code]['status']) : 0;
            $row['key_mask'] = isset($conf[$code]) ? self::maskKey($conf[$code]['api_key']) : '';
            $list[] = $row;
        }
        $dbg = '';
        foreach ($list as $r0) { if ($r0['code'] === 'openai') { $dbg = substr((string)$r0['icon'], 0, 40); break; } }
        return json(['status' => 1, 'data' => $list, 'sections' => self::sectionLabels(), 'icon_debug' => $dbg]);
    }

    /**
     * 服务商列表（AJAX）
     */
    public function index()
    {
        if (request()->isAjax()) {
            $list = Db::name('ai_provider')->where('aid', aid)->order('sort desc, id asc')->select()->toArray();
            foreach ($list as &$v) {
                $v['key_mask'] = self::maskKey($v['api_key']);
                $v['has_key'] = !empty($v['api_key']) ? 1 : 0;
                unset($v['api_key']); // 明文不出后端
            }
            unset($v);
            return json(['code' => 0, 'data' => $list, 'count' => count($list)]);
        }
        return View::fetch();
    }

    /**
     * 编辑/新增页
     */
    public function edit()
    {
        $id = input('id/d', 0);
        $info = [];
        if ($id) {
            $info = Db::name('ai_provider')->where('aid', aid)->where('id', $id)->find();
            if ($info) {
                $info['key_mask'] = self::maskKey($info['api_key']);
                $info['api_key'] = ''; // 表单不回显明文
            }
        }
        View::assign('info', $info ?: []);
        View::assign('catalog', self::ntCatalog(aid));
        return View::fetch();
    }

    /**
     * 保存（code 唯一；密钥留空=不修改）
     */
    public function save()
    {
        $data = input('post.info/a');
        $id = intval($data['id'] ?? 0);
        $code = trim((string)($data['code'] ?? ''));
        $name = trim((string)($data['name'] ?? ''));
        // 目录来自 NodeTool 引擎：新增必须从引擎清单选择；名称默认跟随引擎
        $cat = self::ntCatalog(aid);
        if (!$id) {
            if (!isset($cat[$code])) return json(['status' => 0, 'msg' => '请从 NodeTool 服务商清单中选择']);
            if ($name === '') $name = $cat[$code]['name'];
        }
        if (!preg_match('/^[a-z][a-z0-9_]{1,29}$/', $code)) {
            return json(['status' => 0, 'msg' => '服务商标识需小写字母开头（a-z0-9_，2-30位）']);
        }
        if ($name === '') return json(['status' => 0, 'msg' => '请填写服务商名称']);
        $dup = Db::name('ai_provider')->where('aid', aid)->where('code', $code)->where('id', '<>', $id)->find();
        if ($dup) {
            // 卡片点击配置：同标识已存在则更新（upsert），密钥留空=不修改
            $id = intval($dup['id']);
        }
        $row = [
            'aid' => aid,
            'code' => $code,
            'name' => $name,
            'base_url' => trim((string)($data['base_url'] ?? '')),
            'status' => intval($data['status'] ?? 1) == 1 ? 1 : 0,
            'sort' => intval($data['sort'] ?? 0),
            'updatetime' => time(),
        ];
        $key = trim((string)($data['api_key'] ?? ''));
        if ($id) {
            if ($key !== '') $row['api_key'] = $key;
            Db::name('ai_provider')->where('aid', aid)->where('id', $id)->update($row);
        } else {
            if ($key === '') return json(['status' => 0, 'msg' => '新增服务商请填写密钥']);
            $row['api_key'] = $key;
            $row['createtime'] = time();
            $id = Db::name('ai_provider')->insertGetId($row);
        }
        \app\common\System::plog('AI服务商保存：' . $code . '（' . $name . '）');
        return json(['status' => 1, 'msg' => '保存成功', 'url' => (string)url('index')]);
    }

    /**
     * 删除（被模型引用时禁止）
     */
    public function del()
    {
        $id = input('post.id/d');
        $row = Db::name('ai_provider')->where('aid', aid)->where('id', $id)->find();
        if (!$row) return json(['status' => 0, 'msg' => '服务商不存在']);
        $used = Db::name('ai_model')->where('aid', aid)->where('provider', $row['code'])->count();
        if ($used > 0) return json(['status' => 0, 'msg' => '该服务商下仍有 ' . $used . ' 个模型，请先调整模型归属']);
        Db::name('ai_provider')->where('id', $id)->delete();
        \app\common\System::plog('AI服务商删除：' . $row['code']);
        return json(['status' => 1, 'msg' => '删除成功']);
    }

    /**
     * 连接测试：用该服务商密钥发一次最小请求验证有效性
     */
    public function test()
    {
        $id = input('post.id/d');
        $code = trim((string)input('post.code', ''));
        $q = Db::name('ai_provider')->where('aid', aid);
        $row = $id ? $q->where('id', $id)->find() : ($code !== '' ? $q->where('code', $code)->find() : null);
        if (!$row) return json(['status' => 0, 'msg' => '服务商不存在']);
        if (empty($row['api_key'])) return json(['status' => 0, 'msg' => '尚未配置密钥']);
        $key = (string)$row['api_key'];
        $code = (string)$row['code'];
        // 各服务商官方测试端点（GET 优先，轻量）；自定义 base_url 优先
        $custom = !empty($row['base_url']) ? rtrim($row['base_url'], '/') : '';
        $getTests = [
            'openai' => ['https://api.openai.com/v1/models', 'bearer'],
            'anthropic' => ['https://api.anthropic.com/v1/models', 'x-api-key'],
            'gemini' => ['https://generativelanguage.googleapis.com/v1beta/models?key=' . urlencode($key), 'none'],
            'huggingface' => ['https://huggingface.co/api/whoami-v2', 'bearer'],
            'deepseek' => ['https://api.deepseek.com/models', 'bearer'],
            'groq' => ['https://api.groq.com/openai/v1/models', 'bearer'],
            'mistral' => ['https://api.mistral.ai/v1/models', 'bearer'],
            'xai' => ['https://api.x.ai/v1/models', 'bearer'],
            'together' => ['https://api.together.xyz/v1/models', 'bearer'],
            'cohere' => ['https://api.cohere.com/v1/models', 'bearer'],
            'openrouter' => ['https://openrouter.ai/api/v1/models', 'bearer'],
            // Kie.ai 官方额度端点（与引擎 kie-credits 路由同源，Bearer 鉴权）
            'kie' => ['https://api.kie.ai/api/v1/chat/credit', 'bearer'],
            'fal' => ['https://api.fal.ai/v1/account/billing', 'bearer'],
            'replicate' => ['https://api.replicate.com/v1/account', 'bearer'],
            'elevenlabs' => ['https://api.elevenlabs.io/v1/user', 'xi-api-key'],
        ];
        if ($custom !== '') {
            $url = $custom . '/models';
            $headers = ['Authorization: Bearer ' . $key];
        } elseif (isset($getTests[$code])) {
            $url = $getTests[$code][0];
            $headers = $getTests[$code][1] === 'bearer' ? ['Authorization: Bearer ' . $key]
                : ($getTests[$code][1] === 'x-api-key' ? ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01']
                : ($getTests[$code][1] === 'xi-api-key' ? ['xi-api-key: ' . $key] : []));
        } elseif (in_array($code, ['bailian', 'alibaba'], true)) {
            // 百炼/阿里云：最小 chat 请求
            $url = 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions';
            $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $key];
        } else {
            // 无官方测试端点映射：如实提示，不错用其他服务商端点
            return json(['status' => 0, 'msg' => '该服务商暂不支持连接测试（无官方测试端点映射），密钥已保存，可直接使用']);
        }
        $isPost = ($custom === '' && !isset($getTests[$code]));
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => $headers,
        ];
        if ($isPost) {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode(['model' => 'qwen-flash', 'messages' => [['role' => 'user', 'content' => 'hi']], 'max_tokens' => 1]);
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false) return json(['status' => 0, 'msg' => '网络错误：' . $err]);
        $j = json_decode((string)$resp, true);
        // Kie 等服务商 HTTP200 但 body code≠200 视为失败（401密钥无效/402余额不足）
        if ($http == 200 && is_array($j) && isset($j['code']) && intval($j['code']) !== 200) {
            $bm = isset($j['msg']) ? (string)$j['msg'] : ('code ' . $j['code']);
            if (intval($j['code']) == 401) return json(['status' => 0, 'msg' => '密钥无效：' . mb_substr($bm, 0, 120)]);
            if (intval($j['code']) == 402) return json(['status' => 1, 'msg' => '密钥有效，但账户余额不足：' . mb_substr($bm, 0, 80)]);
            return json(['status' => 0, 'msg' => '测试失败：' . mb_substr($bm, 0, 120)]);
        }
        if ($http == 200) return json(['status' => 1, 'msg' => '连接成功，密钥有效']);
        $msg = isset($j['error']['message']) ? $j['error']['message'] : (isset($j['msg']) ? $j['msg'] : (isset($j['message']) ? $j['message'] : ('HTTP ' . $http)));
        if ($http == 401 || $http == 403 || stripos($msg, 'api key') !== false || stripos($msg, 'apikey') !== false || stripos($msg, 'invalid') !== false && $http != 400) {
            return json(['status' => 0, 'msg' => '密钥无效：' . mb_substr($msg, 0, 120)]);
        }
        // 400/404 模型或路径问题但鉴权通过
        if ($http == 400 || $http == 404) return json(['status' => 1, 'msg' => '密钥鉴权通过（端点响应：' . mb_substr($msg, 0, 80) . '）']);
        return json(['status' => 0, 'msg' => '测试失败：' . mb_substr($msg, 0, 120)]);
    }
}
