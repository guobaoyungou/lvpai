# 自拍功能 · 人脸识别 sidecar 部署说明

本地部署的人脸识别微服务（Python 3.10+，仅监听 `127.0.0.1:18630`）。
PHP 侧客户端：`extend/photo/FaceClient.php`；契约见 `main.py` 文件头注释。

## 一、部署步骤（服务器 ai.eivie.cn）

```bash
# 1) 安装 Python 3.10+（dnf 环境示例；devel 必装——insightface 0.7.3 无 cp311 预编 wheel，源码编译需 Python.h）
sudo dnf install -y python3.11 python3.11-pip python3.11-devel

# 2) 建虚拟环境（与项目代码同目录，避免污染系统包；网络慢可用清华镜像）
cd /home/www/ai.eivie.cn/install/selfie_face_service
python3.11 -m venv venv
./venv/bin/pip install -r requirements.txt
#   镜像源：./venv/bin/pip install -i https://pypi.tuna.tsinghua.edu.cn/simple -r requirements.txt

# 3) 生成密钥（写入系统环境文件，不进仓库）
openssl rand -hex 16 | sudo tee /etc/selfie_face.env <<< "SELFIE_FACE_SECRET=$(openssl rand -hex 16)"

# 4) systemd 常驻（单元文件已在本目录）
sudo cp selfie_face.service /etc/systemd/system/
#   按 /etc/selfie_face.env 调整单元文件后：
sudo systemctl daemon-reload && sudo systemctl enable --now selfie_face
sudo systemctl status selfie_face

# 5) 模型预下载（buffalo_l 约 280MB；首次 analyze 懒加载自动下载需外网，慢网建议预置）
sudo -u www mkdir -p /home/www/.insightface/models/buffalo_l
curl -L -o /tmp/buffalo_l.zip "https://github.com/deepinsight/insightface/releases/download/v0.7/buffalo_l.zip"
sudo -u www unzip -o /tmp/buffalo_l.zip -d /home/www/.insightface/models/buffalo_l/

# 6) 冒烟验证（首次加载模型约 5 秒）
curl http://127.0.0.1:18630/health
# 期望：{"status":"ok","model":"buffalo_l","loaded":false}
```

> 模型文件：insightface 首次运行自动下载 `buffalo_l`（约 280MB）到运行用户家目录
> `~/.insightface/models/`；离线部署可先在有网机器下载后拷贝该目录。

## 二、与 PHP 侧的对接

1. 执行 `install/selfie_tables.sql`（建 5 张 ddwx_selfie_* 表 + 种子配置）。
2. 后台「创作 → 自拍设置」：
   - 人脸服务地址默认 `http://127.0.0.1:18630`；
   - face_secret 填 `/etc/selfie_face.env` 中的 `SELFIE_FACE_SECRET`；
   - webhook_secret 替换种子值（CHANGE_ME_SELFIE_WEBHOOK_SECRET）；
   - 点「测试连接」应返回「连接成功（模型：buffalo_l）」。
3. `custom.php` 白名单已含 `selfie_module`（灰度总开关）。

## 三、nginx 运维项（必做）

自拍原图与成品存私有目录，nginx 需 deny 直读（与既有 `upload/ot_private/` 同款写法）：

```nginx
location ^~ /upload/selfie_private/ {
    deny all;
    return 404;
}
```

## 四、crontab 留存清理（合规）

```cron
0 4 * * * cd /home/www/ai.eivie.cn && php think selfie:cleanup
```

## 五、许可与商用风险（重要）

- InsightFace 代码为 MIT 许可；**buffalo_l 预训练权重仅限非商用研究用途**。
- 商用上线三选一（技术方案 §10 D1）：
  a) 向 InsightFace 购买商业许可（精度最优，推荐）；
  b) 替换为 CompreFace（Apache-2.0，可商用；精度略低、需 Docker、无性别年龄需补模型）；
  c) 用 InsightFace 代码框架自训商用权重。
- 本服务接口契约（/health /analyze /embed /match）已按可替换设计抽象，
  更换底层引擎时 PHP 侧 `FaceClient.php` 无需改动。

## 六、接口契约速查

| 接口 | 入参 | 出参 | PHP 超时 |
|---|---|---|---|
| GET /health | — | `{status,model,loaded}` | 3s |
| POST /analyze | `{image:<base64>}` | `{faces:[{bbox,score,gender,age,age_group,smile,embedding[512]}]}` | 8s |
| POST /embed | `{image:<base64>}` | `{face:{...最大脸}}` | 8s |
| POST /match | `{probe[512],candidates:[{id,emb[512]}]}` | `{hits:[{id,score}...降序]}` | 5s |
