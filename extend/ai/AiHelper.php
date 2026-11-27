<?php
// +----------------------------------------------------------------------
// | AI通用生成模块 — 辅助工具
// +----------------------------------------------------------------------
namespace ai;

use think\facade\Db;

class AiHelper
{
    /**
     * 从数据库加载配置并创建AI实例（唯一入口）
     * 配置读取优先级：商户 ai_set(bid>0) 覆盖 平台 ai_set(bid=0)
     * @param int $aid 应用ID
     * @return AiInterface|null
     */
    public static function getProvider(int $aid,$bid=0)
    {
        $config = self::getConfig($aid, $bid);
        if (empty($config)) {
            return null;
        }

        $provider = $config['provider'] ?? 'bailian';
        $config = self::applyProviderKey($aid, $provider, $config);
        $inst = AiFactory::create($aid, $provider, $config);
        if (!$inst && $provider !== 'bailian') {
            // 该服务商 PHP 驱动未实现（二期）：回退百炼驱动但保留租户密钥/地址配置
            $inst = AiFactory::create($aid, 'bailian', $config);
        }
        return $inst;
    }

    /**
     * 服务商密钥三级解析：租户 ai_provider 行（启用且密钥非空）覆盖 api_key/base_url；
     * 商户覆盖（business.ai_api_key）在 getConfig 中已应用且优先级最高，此处不覆盖商户密钥
     */
    public static function applyProviderKey(int $aid, string $provider, array $config): array
    {
        try {
            $row = Db::name('ai_provider')->where('aid', $aid)->where('code', $provider)->where('status', 1)->find();
            // 引擎目录码 alibaba 与存量 bailian 行互通
            if (!$row && $provider === 'bailian') {
                $row = Db::name('ai_provider')->where('aid', $aid)->where('code', 'alibaba')->where('status', 1)->find();
            }
            if (!$row && $provider === 'alibaba') {
                $row = Db::name('ai_provider')->where('aid', $aid)->where('code', 'bailian')->where('status', 1)->find();
            }
        } catch (\Throwable $e) {
            return $config; // 表不存在（未部署）时保持原逻辑
        }
        if ($row && !empty($row['api_key']) && empty($config['_merchant_key'])) {
            $config['api_key'] = $row['api_key'];
            if (!empty($row['base_url'])) $config['base_url'] = $row['base_url'];
        }
        return $config;
    }

    /** 服务商显示名映射（DB 优先，内置兜底） */
    public static function providerNames(int $aid): array
    {
        $names = ['bailian' => '阿里百炼'];
        try {
            $rows = Db::name('ai_provider')->where('aid', $aid)->column('name', 'code');
            foreach ($rows as $code => $name) { $names[$code] = $name; }
        } catch (\Throwable $e) {}
        return $names;
    }

    /**
     * 获取AI配置（两级查找：商户配置覆盖平台配置）
     * @param int $aid 应用ID
     * @param int $bid 商户ID（0=仅平台配置）
     * @return array|null
     */
    public static function getConfig(int $aid,$bid=0)
    {
        // 先查平台全局配置（bid=0），包含 api_key/billing_mode/token_rate 等
        $platformConfig = Db::name('ai_set')
            ->where('aid', $aid)
            ->where('bid', 0)
            ->where('status', 1)
            ->find();
        if (empty($platformConfig) || empty($platformConfig['api_key'])) {
            return null;
        }

        $config = $platformConfig;

        // 商户级配置：仅覆盖模型选择字段（text/image/video_model）
        if ($bid > 0) {
            $bizConfig = Db::name('ai_set')
                ->where('aid', $aid)
                ->where('bid', $bid)
                ->find();
            if (!empty($bizConfig)) {
                if (!empty($bizConfig['text_model'])) {
                    $model_exit = Db::name('ai_model')->where('aid', $aid)->where('name', $bizConfig['text_model'])->where('status',1)->find();
                    if(empty($model_exit)){
                        $config['text_model'] = $platformConfig['text_model'];
                    }
                }
                if (!empty($bizConfig['image_model'])) {
                    $model_exit = Db::name('ai_model')->where('aid', $aid)->where('name', $bizConfig['image_model'])->where('status',1)->find();
                    if(empty($model_exit)){
                        $config['image_model'] = $platformConfig['image_model'];
                    }
                }
                if (!empty($bizConfig['video_model'])) {
                    $model_exit = Db::name('ai_model')->where('aid', $aid)->where('name', $bizConfig['video_model'])->where('status',1)->find();
                    if(empty($model_exit)){
                        $config['video_model'] = $platformConfig['video_model'];
                    }
                }
            }

            // api_key：商户可覆盖（已有逻辑，优先级最高）
            $business_key = Db::name('business')->where('id', $bid)->value('ai_api_key');
            if (!empty($business_key)) {
                $config['api_key'] = $business_key;
                $config['_merchant_key'] = 1; // applyProviderKey 不覆盖商户密钥
            }
        }

        return $config;
    }

    /**
     * 下载远程图片/视频到本地，并走现有图片处理流程
     * 1. 下载文件到 upload/{aid}/{date}/
     * 2. 调用 Pic 生成缩略图
     * 3. 调用 Pic::uploadoss() 同步到 OSS
     * 4. 记录到 admin_upload 表
     *
     * @param string $url  远程URL
     * @param int    $aid  应用ID
     * @param string $type 文件类型 image/video
     * @param int    $bid  商户ID（写入 admin_upload 用）
     * @param int    $uid  操作人ID（写入 admin_upload 用）
     * @return string|false 本地相对路径，失败返回false
     */
    public static function downloadMedia(string $url, int $aid, string $type = 'image', int $bid = 0, int $uid = 0)
    {
        if (empty($url)) {
            return false;
        }

        // 1. 生成本地保存路径
        $date = date('Ymd');
        $saveDir = './upload/' . $aid . '/' . $date;
        if (!is_dir($saveDir)) {
            mkdir($saveDir, 0777, true);
        }

        // 从URL提取扩展名
        $urlPath = parse_url($url, PHP_URL_PATH);
        $ext = pathinfo($urlPath, PATHINFO_EXTENSION);
        if (empty($ext) || strlen($ext) > 5) {
            $ext = ($type === 'video') ? 'mp4' : 'jpg';
        }
        $ext = strtolower($ext);
        // 安全检查：只允许图片和视频扩展名
        $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'mp4', 'avi', 'mov', 'flv'];
        if (!in_array($ext, $allowedExts)) {
            $ext = 'jpg';
        }

        $filename = 'ai_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $localPath = $saveDir . '/' . $filename;
        $relativePath = 'upload/' . $aid . '/' . $date . '/' . $filename;

        // 2. 下载远程文件
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
        $fileContent = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($fileContent === false || $httpCode !== 200) {
            writeLog('AI downloadMedia failed: url=' . $url . ' httpCode=' . $httpCode, 'ai_helper');
            return false;
        }

        // 3. 写入本地文件
        $writeResult = file_put_contents($localPath, $fileContent);
        if ($writeResult === false) {
            writeLog('AI downloadMedia write failed: path=' . $localPath, 'ai_helper');
            return false;
        }
        $relativePath = PRE_URL .'/'. $relativePath;

        // 4. 图片类型：getimagesize 校验 + OSS同步；视频跳过（getimagesize 只对图片有效，对视频会误判失败）
        $imgWidth  = 0;
        $imgHeight = 0;
        if ($type === 'image') {
            $imgInfo = @getimagesize($localPath);
            if (!$imgInfo) {
                writeLog('AI downloadMedia invalid image: path=' . $localPath, 'ai_helper');
                @unlink($localPath);
                return false;
            }
            $imgWidth  = $imgInfo[0];
            $imgHeight = $imgInfo[1];
        }
        // 同步到OSS（如果已配置）
        if (class_exists('\app\common\Pic')) {
            try {
                $relativePath = \app\common\Pic::uploadoss($relativePath, false, true, $aid);
            } catch (\Exception $e) {
                writeLog('AI downloadMedia uploadoss failed: ' . $e->getMessage(), 'ai_helper');
            }
        }

        // 5. 获取或创建"AI生成"分组
        $gid = self::getOrCreateAiGroup($aid, $uid);

        // 6. 记录到 admin_upload 表（图片和视频都记录；图片宽高在第4步获取，视频为0）
        try {
            $fileSize = strlen($fileContent);
            $fileHash = sha1($fileContent);
            $uploadType = ($type === 'video') ? 'video' : $ext;
            Db::name('admin_upload')->insert([
                'aid'        => $aid,
                'bid'        => $bid,
                'uid'        => $uid,
                'name'       => $filename,
                'dir'        => $date,
                'url'        => $relativePath,
                'type'       => $uploadType,
                'width'      => $imgWidth,
                'height'     => $imgHeight,
                'bsize'      => $fileSize,
                'hash'       => $fileHash,
                'createtime' => time(),
                'gid'        => $gid,
                'platform'   => 'ht',
            ]);
        } catch (\Exception $e) {
            writeLog('AI downloadMedia admin_upload insert failed: ' . $e->getMessage(), 'ai_helper');
        }

        return $relativePath;
    }

    /**
     * 计算一次AI生成的扣费（统一按Token计量）
     * - 文本模型：API实际token × 官方定价(元/百万Token) → 元 → × token_rate → Token
     *   预检时 $result['_est_usage'] 传入估算token，扣费时用 $result['response']['usage'] 实际值
     *   无官方定价时回退按 charge_value 或 total_tokens
     * - 图片/视频：charge_value(元) × token_rate × 张数/秒数 × 倍数
     * @param array $model           模型元数据（getModelMeta 返回值）
     * @param array $result          API结果 或 ['_est_usage'=>估算usage]（预检用）
     * @param int   $count           图片张数
     * @param int   $duration        视频秒数
     * @param int   $tokenRate       1元=多少token
     * @param float $tokenMultiplier 扣费倍数
     * @return array ['tokens'=>int, 'yuan'=>float] tokens=扣除Token数, yuan=官方成本(元)
     */
    public static function calcTokenCost(array $model, array $result, int $count, int $duration, int $tokenRate, float $tokenMultiplier): array
    {
        $type = ($model['type'] ?? '') === 'text' ? 'token' : 'amount';

        if ($type === 'token') {
            // 文本模型：API实际token × 官方定价
            $usage = ($result['response']['usage'] ?? []) ?: ($result['_est_usage'] ?? []);
            $in    = (int)($usage['prompt_tokens'] ?? 0);
            $out   = (int)($usage['completion_tokens'] ?? 0);
            $inP   = (float)($model['input_price'] ?? 0);
            $outP  = (float)($model['output_price'] ?? 0);
            $money  = ($inP > 0 || $outP > 0) ? ($in * $inP + $out * $outP) / 1000000 : 0;
            $tokens = (int)round($money * $tokenRate * $tokenMultiplier);
            // 回退：无官方定价时按 charge_value 或 total_tokens
            if ($tokens <= 0) {
                $base = max((float)($model['charge_value'] ?? 0), (int)($usage['total_tokens'] ?? 0));
                $tokens = (int)round($base * $tokenMultiplier);
            }
            return ['tokens' => $tokens, 'money' => round($money, 6)];
        }

        // 图片/视频模型：金额 × 汇率 × 数量/时长（video按秒数，image按张数）
        $cv    = (float)($model['charge_value'] ?? 0);
        $mult  = ($model['type'] === 'video' && $duration > 0) ? $duration : max($count, 1);
        $money  = round($cv * $mult, 4);
        $tokens = (int)round($cv * $tokenRate * $mult * $tokenMultiplier);
        return ['tokens' => $tokens, 'money' => $money];
    }

    /**
     * 下载外网图片到内存（用于转 Base64 data URI）
     * @param string $url
     * @param int    $maxSize 最大字节数
     * @return array|null ['data'=>二进制内容, 'mime'=>Content-Type] 失败返回null
     */
    public static function downloadToMemory(string $url, int $maxSize)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        $data = curl_exec($ch);
        $httpCode    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($data === false || $httpCode >= 400 || strlen($data) > $maxSize) {
            return null;
        }

        $mime = '';
        if ($contentType) {
            $mime = strtolower(trim(explode(';', $contentType)[0]));
            // 仅接受 image 类型，其余交给扩展名推断
            if (strpos($mime, 'image/') !== 0) $mime = '';
        }
        return ['data' => $data, 'mime' => $mime];
    }

    /**
     * 获取分类完整路径（递归取父级）
     * P3优化：单次请求内缓存已查询的分类，避免重复查库
     * @param int $cid 分类ID
     * @return string 如 "服装 > 女装 > 连衣裙"
     */
    private static $categoryCache = [];
    public static function getCategoryPath(int $cid)
    {
        $names = [];
        $id = intval($cid);
        while ($id > 0) {
            // 先查缓存
            if (isset(self::$categoryCache[$id])) {
                $cat = self::$categoryCache[$id];
            } else {
                $cat = Db::name('shop_category')->where('id', $id)->find();
                if ($cat) {
                    self::$categoryCache[$id] = $cat;
                }
            }
            if (!$cat) {
                break;
            }
            array_unshift($names, $cat['name']);
            $id = intval($cat['pid'] ?? 0);
        }
        return implode(' > ', $names);
    }

    /**
     * 获取商品规格摘要
     * P3优化：限制查询数量，避免规格过多时prompt过长
     * @param int $proid 商品ID
     * @return string 如 "商品规格变体: 红色-S码, 蓝色-M码"
     */
    public static function getSpecSummary(int $proid)
    {
        $guiges = Db::name('shop_guige')->where('proid', $proid)->limit(20)->select();
        if (empty($guiges)) {
            return '';
        }
        $specs = [];
        foreach ($guiges as $g) {
            if (!empty($g['skuname'])) {
                $specs[] = $g['skuname'];
            }
        }
        return $specs ? '商品规格变体: ' . implode(', ', array_unique($specs)) : '';
    }


    /**
     * 获取或创建"AI生成"上传分组，返回分组ID
     */
    private static function getOrCreateAiGroup(int $aid, int $uid): int
    {
        $group = Db::name('admin_upload_group')
            ->where('aid', $aid)
            ->where('uid', $uid)
            ->where('name', 'AI生成')
            ->where('pid', 0)
            ->find();
        if (!empty($group)) {
            return (int)$group['id'];
        }
        return (int)Db::name('admin_upload_group')->insertGetId([
            'aid'        => $aid,
            'uid'        => $uid,
            'name'       => 'AI生成',
            'createtime' => time(),
            'pid'        => 0,
            'sort'       => 0,
        ]);
    }
}
