# 文档维护指南

本站基于 [**Docsify v4.13.1**](https://docsify.js.org)（MIT 协议开源文档站点生成器）搭建，**零构建**：全部内容即 Markdown，改完保存刷新即生效。前端依赖已本地化（`assets/vendor/`），**无任何运行时 CDN 依赖**，内网可用。

## 选型说明

| 候选 | 结论 | 理由 |
|---|---|---|
| **Docsify** ✅ | 采用 | 零构建（改 .md 即生效，契合「本地镜像改 → push231.sh 单文件回传 → 立即生效」的团队工作流）；纯静态可被 nginx 直接托管；中文生态好 |
| VitePress | 备选 | 需每次 `build` 再部署 dist 目录，单文件推送工作流下维护成本高 |
| Swagger UI | 备选 | 需维护 openapi.yaml（团队不熟悉）；更新日志/业务说明页需外挂 |
| ShowDoc | 备选 | 需独立 PHP+MySQL 服务，运维面扩大 |

## 目录结构

```
api-docs/
├─ index.html            # 站点入口：docsify 配置（主题/搜索/复制按钮/徽章样式）
├─ home.md               # 首页（注：README/changelog.md 等文件名被服务器 WAF 精确拦截，故用 home/release-notes 命名）
├─ _sidebar.md           # 左侧导航（按模块组织的唯一入口，加接口先改这里）
├─ release-notes.md          # 更新日志（版本/日期/新增/修改/废弃）
├─ maintain.md           # 本页
├─ guide/                # 通用规范（与具体接口无关的横切内容）
│  ├─ conventions.md     #   调用约定（协议/格式/幂等/CORS）
│  ├─ auth.md            #   认证与鉴权（双 token/scope/桥接）
│  ├─ errors.md          #   错误码总表
│  ├─ rate-limits.md     #   限流矩阵
│  └─ examples.md        #   接入示例（客户端时序 + 场景串接）
├─ api/                  # 接口明细（一个模块一个文件 = 一个导航分组）
│  ├─ system.md          #   健康检查
│  ├─ auth.md            #   认证 ×7
│  ├─ user.md            #   用户 ×3
│  ├─ member.md          #   会员等级 ×2
│  └─ business.md        #   多商户 ×5
└─ assets/
   └─ vendor/            # 本地化前端依赖（docsify 核心/主题/搜索/复制/图片缩放）
      ├─ docsify.min.js  #   v4.13.1
      ├─ vue.css         #   主题（已移除 Google Fonts 外链）
      ├─ search.min.js / copy-code.min.js / zoom-image.min.js
```

## 日常维护

### 新增一个接口（例：`GET /vip/plans`）

1. 打开对应模块文件（无则新建 `api/vip.md`）；
2. 复制任一既有接口的三段式结构（标题 → `<p><span class="method m-get">GET</span><code>/v1/...</code>　鉴权：…</p>` → 参数表 → 响应示例 → 典型错误）；
3. `_sidebar.md` 增加导航项（新模块需加分组标题）；
4. `release-notes.md` 顶部（最新版本节内）追加一行变更记录。

### 记录一次版本变更

在 `release-notes.md` 顶部新建版本节（新版本在最上）：

```markdown
## v1.3　YYYY-MM-DD　（一句话主题）

**范围**：影响的模块。对应实现 commit `<hash>`。

| 类型 | 接口/能力 | 说明 |
|---|---|---|
| <span class="chg chg-add">新增</span> | `GET /vip/plans` | …… |
| <span class="chg chg-mod">修改</span> | `POST /auth/login` | 行为差异说明（老客户端是否受影响） |
| <span class="chg chg-dep">废弃</span> | `GET /xxx` | v1.6 下线；替代：`GET /yyy` |
```

### 新增错误码 / 调整限流

同步修改 `guide/errors.md` / `guide/rate-limits.md`，并在 changelog 记一行。

## 本地启动

方式一（推荐，零依赖）：

```bash
python api-docs/serve.py            # 或：python -m http.server 8187 -d api-docs
# 浏览器打开 http://127.0.0.1:8187
```

方式二（有 Node 环境）：

```bash
npx docsify-cli serve api-docs      # 端口 3000
```

> ⚠ Docsify 通过 XHR 加载 .md 文件，**必须经 HTTP 服务访问**，直接双击 index.html（file:// 协议）无法渲染。

## 部署到线上（静态托管）

目录为纯静态文件，推送到服务器 webroot 即可经 nginx 访问（无 PHP 执行面，符合 webroot 安全纪律）：

```bash
# 方式一：整目录推送（首次）
ssh root@192.168.12.231 'mkdir -p /home/www/eivie.cn/api-docs/assets/vendor'
for f in $(cd api-docs && find . -type f | sed 's|^\./||'); do
  bash C:/Users/Administrator/.workbuddy/tools/push231.sh "api-docs/$f"
done
# 访问：https://api.eivie.cn/api-docs/（或 www 域名同路径）

# 方式二：日常单文件更新（改了 api/user.md）
bash C:/Users/Administrator/.workbuddy/tools/push231.sh api-docs/api/user.md
```

> 若 api 域名未来启用 nginx 白名单（方案 M5），需将 `^~ /api-docs/` 加入放行列表（静态目录，建议同 `/h5/` 一样禁 PHP 执行）。

## 升级 / 更换依赖

`assets/vendor/` 内文件来自 npm 包 `docsify@4.13.1` 与 `docsify-copy-code@2.1.1`（获取方式：`npm pack docsify@4.13.1` 后解包取 `lib/` 下文件）。升级时替换对应文件并回归验证搜索与复制按钮即可；注意 v5+ 已移除内置主题，如升级需改用独立主题包。
