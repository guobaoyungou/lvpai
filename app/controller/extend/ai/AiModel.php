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
// | AI通用生成模块 — 模型管理
// | 支持对 AI 模型进行 CRUD，可从静态配置一键导入
// +----------------------------------------------------------------------
namespace app\controller\extend\ai;

use app\controller\Common;
use think\facade\View;
use think\facade\Db;

class AiModel extends Common
{
    public function initialize()
    {
        parent::initialize();
        if (bid > 0) showmsg('无访问权限');
    }

    /**
     * 模型列表（支持 AJAX）
     */
    public function index()
    {
        if (request()->isAjax()) {
            $where = [['aid', '=', aid]];
            $type = input('type');
            if ($type && in_array($type, ['text', 'image', 'video', 'audio'])) {
                $where[] = ['type', '=', $type];
            }
            $keyword = input('keyword');
            if ($keyword) {
                $where[] = ['name|model_id', 'like', '%' . $keyword . '%'];
            }
            $provider = input('provider');
            if ($provider) {
                $where[] = ['provider', '=', $provider];
            }
            $list = Db::name('ai_model')
                ->where($where)
                ->order('sort desc, id asc')
                ->select()
                ->toArray();

            $provider_names = \ai\AiHelper::providerNames(aid);
            foreach ($list as $k=>$v) {
                $v['provider_name'] = $provider_names[$v['provider']] ?? $v['provider'];
                // 扣费方式由模型类型自动推导：text→token, image/video/audio→amount
                $v['charge_type'] = ($v['type'] === 'text') ? 'token' : 'amount';

                $list[$k] = $v;
            }

            return json(['code' => 0, 'data' => $list, 'count' => count($list)]);
        }
        View::assign('providers', \ai\AiHelper::providerNames(aid));
        return View::fetch();
    }

    /**
     * 编辑/新增页面
     */
    public function edit()
    {
        $id = input('id/d', 0);
        $info = [];
        if ($id) {
            $info = Db::name('ai_model')
                ->where('aid', aid)
                ->where('id', $id)
                ->find();
            if (empty($info)) {
                $info = [];
            }
        }

        // 从 config.php 获取该图片模型支持的尺寸列表（每个模型支持的尺寸不同）
        $imageSizeOptions = [];
        if (!empty($info) && $info['type'] === 'image') {
            $configPath = root_path() . 'extend/ai/bailian/config.php';
            if (file_exists($configPath)) {
                $config = include $configPath;
                foreach (($config['image'] ?? []) as $item) {
                    if (($item['id'] ?? '') === $info['model_id'] && !empty($item['sizes'])) {
                        $imageSizeOptions = $item['sizes'];
                        break;
                    }
                }
            }
        }
        View::assign('imageSizeOptions', $imageSizeOptions);

        View::assign('info', $info);
        return View::fetch();
    }

    /**
     * 保存模型（仅允许编辑 显示名称/扣费数值/排序/状态，禁止手动新增）
     */
    public function save()
    {
        $data = input('post.info/a');
        $id = intval($data['id'] ?? 0);
        if (empty($id)) {
            // 模型仅支持从配置文件导入，禁止手动新增
            return json(['status' => 0, 'msg' => '模型仅支持从配置文件导入，不支持手动添加']);
        }
        if (empty($data['name'])) {
            return json(['status' => 0, 'msg' => '显示名称不能为空']);
        }

        // 仅允许编辑这些字段，其余字段（provider/type/model_id/url等）由配置文件决定，防止篡改
        $updateData = [
            'name'          => $data['name'],
            'charge_value'  => (float)($data['charge_value'] ?? 0),
            'input_price'   => max(0, (float)($data['input_price'] ?? 0)),
            'output_price'  => max(0, (float)($data['output_price'] ?? 0)),
            'sort'          => intval($data['sort'] ?? 0),
            'status'        => intval($data['status'] ?? 0) == 1 ? 1 : 0,
            'sizes'         => trim($data['sizes'] ?? ''),
            'updatetime'    => time(),
        ];
        Db::name('ai_model')
            ->where('aid', aid)
            ->where('id', $id)
            ->update($updateData);
        \app\common\System::plog('AI模型更新：' . $updateData['name']);

        return json(['status' => 1, 'msg' => '保存成功', 'url' => (string)url('index')]);
    }

    /**
     * 批量删除模型
     */
    public function del()
    {
        $ids = input('post.ids/a');
        if (empty($ids)) {
            return json(['status' => 0, 'msg' => '请选择要删除的模型']);
        }
        $count = Db::name('ai_model')
            ->where('aid', aid)
            ->where('id', 'in', $ids)
            ->delete();
        \app\common\System::plog('AI模型删除：' . implode(',', $ids));
        return json(['status' => 1, 'msg' => '删除成功，共删除 ' . $count . ' 条']);
    }

    /**
     * 批量定价：勾选模型统一设置 文本输入/输出单价 或 按次单价（元/张、元/秒）
     * POST ids[], input_price, output_price, charge_value（留空=不修改该项）
     */
    public function batchPrice()
    {
        $ids = input('post.ids/a');
        if (empty($ids)) return json(['status' => 0, 'msg' => '请选择要定价的模型']);
        $ids = array_map('intval', $ids);
        $inRaw = input('post.input_price', '');
        $outRaw = input('post.output_price', '');
        $cvRaw = input('post.charge_value', '');
        $upd = ['updatetime' => time()];
        if ($inRaw !== '' && $inRaw !== null) $upd['input_price'] = max(0, (float)$inRaw);
        if ($outRaw !== '' && $outRaw !== null) $upd['output_price'] = max(0, (float)$outRaw);
        if ($cvRaw !== '' && $cvRaw !== null) $upd['charge_value'] = max(0, (float)$cvRaw);
        if (count($upd) <= 1) return json(['status' => 0, 'msg' => '请至少填写一项价格']);
        $count = Db::name('ai_model')->where('aid', aid)->where('id', 'in', $ids)->update($upd);
        \app\common\System::plog('AI模型批量定价：' . implode(',', $ids) . ' ' . json_encode($upd, JSON_UNESCAPED_UNICODE));
        return json(['status' => 1, 'msg' => '批量定价成功，共 ' . $count . ' 个模型']);
    }

    /**
     * 从已配置服务商加载模型（当前支持 kie）：
     * 模型清单取 NodeTool 引擎自带 kie-manifest.json（196 模型），定价取 Kie 官方 pricing 接口（租户密钥）
     * POST provider=kie, mode=add_new|overwrite
     */
    public function importProvider()
    {
        $provider = trim((string)input('post.provider', 'kie'));
        $mode = input('post.mode', 'add_new') === 'overwrite' ? 'overwrite' : 'add_new';
        if ($provider !== 'kie') {
            return json(['status' => 0, 'msg' => '该服务商暂不支持加载模型清单']);
        }
        $prow = Db::name('ai_provider')->where('aid', aid)->where('code', 'kie')->where('status', 1)->find();
        if (!$prow || empty($prow['api_key'])) {
            return json(['status' => 0, 'msg' => '请先在服务商管理配置 Kie.ai 密钥']);
        }
        // 清单来源：NodeTool 引擎自带 kie-manifest.json（部署时 docker cp 同步到 runtime 缓存；HTTP 兜底）
        $manifest = null;
        $cacheFile = root_path() . 'runtime/ot_kie_manifest.json';
        if (is_file($cacheFile)) {
            $manifest = json_decode((string)file_get_contents($cacheFile), true);
        }
        if (!is_array($manifest) || !$manifest) {
            $cfg = \photo\NodeToolClient::getConfig(aid);
            $base = $cfg ? rtrim((string)$cfg['nodetool_url'], '/') : '';
            if ($base !== '') {
                foreach (['/backend/kie-manifest.json', '/kie-manifest.json'] as $p) {
                    $ch = curl_init($base . $p);
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Host: ai.eivie.cn']]);
                    $raw = curl_exec($ch);
                    $hc = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($hc == 200 && $raw !== false) {
                        $manifest = json_decode((string)$raw, true);
                        if (is_array($manifest) && $manifest) { @file_put_contents($cacheFile, (string)$raw); break; }
                    }
                }
            }
        }
        if (!is_array($manifest) || !$manifest) return json(['status' => 0, 'msg' => '引擎 Kie 模型清单不可读（需部署同步 runtime/ot_kie_manifest.json）']);
        // 官方定价（分页，anchor?model= 解析 modelId；失败不阻断导入）
        $prices = [];
        $priceNote = '';
        $page = 1;
        $pages = 1;
        while ($page <= $pages && $page <= 10) {
            $ch = curl_init('https://api.kie.ai/client/v1/model-pricing/page');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'origin: https://kie.ai', 'referer: https://kie.ai/', 'Authorization: Bearer ' . $prow['api_key']],
                CURLOPT_POSTFIELDS => json_encode(['pageNum' => $page, 'pageSize' => 100, 'modelDescription' => '', 'interfaceType' => '']),
            ]);
            $pr = curl_exec($ch);
            curl_close($ch);
            $pj = json_decode((string)$pr, true);
            if (!is_array($pj) || !isset($pj['data']['records'])) {
                if (is_array($pj) && isset($pj['msg'])) $priceNote = (string)$pj['msg'];
                break;
            }
            foreach ($pj['data']['records'] as $rec) {
                $anchor = (string)($rec['anchor'] ?? '');
                $q = [];
                parse_str((string)parse_url($anchor, PHP_URL_QUERY), $q);
                $mid = isset($q['model']) ? trim((string)$q['model']) : '';
                if ($mid === '') continue;
                $norm = preg_replace('/[^a-z0-9]+/', '', strtolower($mid));
                $usd = floatval($rec['usdPrice'] ?? 0);
                $credit = floatval($rec['creditPrice'] ?? 0);
                $prices[$norm] = ['usd' => $usd, 'credit' => $credit, 'unit' => (string)($rec['creditUnit'] ?? '')];
            }
            $pages = intval($pj['data']['pages'] ?? 1);
            $page++;
        }
        if ($mode === 'overwrite') {
            Db::name('ai_model')->where('aid', aid)->where('provider', 'kie')->delete();
        }
        $existing = array_flip(Db::name('ai_model')->where('aid', aid)->where('provider', 'kie')->column('model_id'));
        $inserted = 0;
        $skipped = 0;
        $now = time();
        foreach ($manifest as $item) {
            $modelId = (string)($item['modelId'] ?? '');
            if ($modelId === '') continue;
            if ($mode === 'add_new' && isset($existing[$modelId])) { $skipped++; continue; }
            $out = (string)($item['outputType'] ?? 'image');
            if (!in_array($out, ['text', 'image', 'video', 'audio'], true)) { $skipped++; continue; }
            $norm = preg_replace('/[^a-z0-9]+/', '', strtolower($modelId));
            $price = isset($prices[$norm]) ? $prices[$norm] : null;
            $chargeValue = $price ? round($price['usd'] * 7.2, 4) : 0; // 官方USD参考价×7.2，可在模型管理调整
            $desc = trim(preg_replace('/\s+/', ' ', (string)($item['description'] ?? '')));
            Db::name('ai_model')->insert([
                'aid' => aid, 'provider' => 'kie', 'type' => $out,
                'model_id' => $modelId, 'name' => (string)($item['title'] ?? $modelId),
                'desc' => mb_substr($desc, 0, 250),
                'url' => '/api/v1/jobs/createTask',
                'charge_type' => $out === 'text' ? 'token' : 'amount',
                'charge_value' => $chargeValue,
                'input_price' => 0, 'output_price' => 0,
                'protocol' => '', 'sizes' => '', 'ref_images' => 0, 'max_ref_images' => 0, 'requires_ref_images' => 0,
                'video_type' => '', 'resolutions' => '', 'ratios' => '',
                'sort' => 0, 'status' => 1, 'createtime' => $now, 'updatetime' => $now,
            ]);
            $inserted++;
        }
        \app\common\System::plog('AI模型从Kie加载：新增' . $inserted . '个（' . $mode . '，定价匹配' . count($prices) . '条）');
        $msg = '加载完成：新增 ' . $inserted . ' 个 Kie 模型' . ($skipped ? '，跳过 ' . $skipped . ' 个（已存在/暂不支持类型）' : '') . '；官方定价匹配 ' . count($prices) . ' 条';
        if (!count($prices)) {
            $msg .= $priceNote !== '' ? '（官方定价接口返回：' . mb_substr($priceNote, 0, 60) . '，当前区域受限；模型参考价为0，请用批量定价设置）' : '（官方定价不可用，模型参考价为0，请用批量定价设置）';
        }
        return json(['status' => 1, 'msg' => $msg]);
    }

    /**
     * 从 extend/ai/bailian/config.php 导入模型（静态方法）
     * 供 AiSet 首次进入设置时自动调用，无需实例化控制器
     * @param int    $aid    应用ID
     * @param string $mode   导入模式：auto=首次自动导入(已有则跳过)，overwrite=全部覆盖，add_new=只处理新增
     * @return array ['status' => 1|0, 'msg' => '...']
     */
    public static function importFromConfig($aid, $mode = 'auto')
    {
        $configPath = root_path() . 'extend/ai/bailian/config.php';
        if (!file_exists($configPath)) {
            return ['status' => 0, 'msg' => '配置文件不存在：extend/ai/bailian/config.php'];
        }

        $config = include $configPath;
        if (empty($config) || !is_array($config)) {
            return ['status' => 0, 'msg' => '配置文件格式错误'];
        }

        // 首次自动导入：已有模型则跳过，避免每次访问都重复导入
        if ($mode === 'auto') {
            $existing = Db::name('ai_model')->where('aid', $aid)->count();
            if ($existing > 0) {
                return ['status' => 1, 'msg' => '模型已存在，跳过导入'];
            }
        } elseif ($mode === 'overwrite') {
            // 强制覆盖导入：先清空该应用所有模型
            Db::name('ai_model')->where('aid', $aid)->delete();
        }

        // add_new 模式：收集已存在的 model_id，只插入新增的
        $existingIds = [];
        if ($mode === 'add_new') {
            $existingIds = array_flip(Db::name('ai_model')->where('aid', $aid)->column('model_id'));
        }

        $inserted = 0;
        $now = time();

        foreach (['text', 'image', 'video'] as $type) {
            $models = $config[$type] ?? [];
            foreach ($models as $item) {
                $modelId = $item['id'] ?? '';
                if (empty($modelId)) continue;

                // add_new 模式：已存在的模型跳过，不删除不修改
                if ($mode === 'add_new' && isset($existingIds[$modelId])) {
                    continue;
                }

                $row = [
                    'aid'        => $aid,
                    'provider'   => 'bailian',
                    'type'       => $type,
                    'model_id'   => $modelId,
                    'name'       => $item['name'] ?? $modelId,
                    'desc'       => $item['desc'] ?? '',
                    'url'        => $item['url'] ?? '',
                    // 扣费方式由模型类型自动推导：text→token, image/video→amount
                    'charge_type'    => ($type === 'text') ? 'token' : 'amount',
                    'charge_value'   => (float)($item['charge_value'] ?? 0),
                    // 文本模型官方定价（元/百万Token），供按API实际消耗换算
                    'input_price'    => (float)($item['input_price'] ?? 0),
                    'output_price'   => (float)($item['output_price'] ?? 0),
                    'sort'       => 0,
                    'status'     => 1,
                    'createtime' => $now,
                    'updatetime' => $now,
                ];

                if ($type === 'image') {
                    $row['protocol']   = $item['protocol'] ?? '';
                    // 取该模型支持的尺寸（单选，取第一个作为默认），不再硬编码 640*640
                    $row['sizes']      = !empty($item['sizes']) ? reset($item['sizes']) : '1024*1024';
                    $row['ref_images'] = !empty($item['ref_images']) ? 1 : 0;
                    $row['max_ref_images'] = $item['max_ref_images'] ?? 0;
                    $row['requires_ref_images'] = !empty($item['requires_ref_images']) ? 1 : 0;
                }

                if ($type === 'video') {
                    $row['video_type'] = $item['type'] ?? '';
                    $row['resolutions'] = '720P';
                    $row['ratios']      = '1-1';
                    $row['ref_images'] = !empty($item['ref_images']) ? 1 : 0;
                    $row['max_ref_images'] = $item['max_ref_images'] ?? 0;
                    $row['requires_ref_images'] = !empty($item['requires_ref_images']) ? 1 : 0;
                }

                Db::name('ai_model')->insert($row);
                $inserted++;
            }
        }

        $modeText = ['auto' => '首次自动导入', 'overwrite' => '覆盖导入', 'add_new' => '新增导入'];
        \app\common\System::plog('AI模型' . ($modeText[$mode] ?? $mode) . '：' . $inserted . '个');
        return [
            'status' => 1,
            'msg'    => '导入完成，共导入 ' . $inserted . ' 个模型',
        ];
    }

    /**
     * 一键导入模型（AJAX接口，后台手动点击按钮调用）
     * mode: overwrite=全部覆盖，add_new=只处理新增
     */
    public function import()
    {
        $mode = input('post.mode', 'overwrite');
        if (!in_array($mode, ['overwrite', 'add_new'])) {
            $mode = 'overwrite';
        }
        $result = self::importFromConfig(aid, $mode);
        return json($result);
    }
}
