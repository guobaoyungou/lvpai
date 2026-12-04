# AI推荐组件（airecommend）取证与设计文档

- 日期：2026-12-01
- 参照：抖音移动端「推荐」流（用户提供截图：火锅涮羊肉视频卡片）
- 关联任务：在页面设计器 AI组件分组、`aitpl` 之后新增 `airecommend`（AI推荐）组件，六落点增量实现

## 一、抖音推荐流取证（截图分析）

1. **整体布局形态**：顶部频道 Tab（热点/关注/团购/商城/同城/推荐）+ 沉浸式**单列大卡片流**，卡片近似整屏（约 9:16），上下滑动切换内容；内容区为视频/多图，视频自动播放（静音循环），多图自动轮播。
2. **卡片结构**（自上而下）：
   - 内容区：全屏视频或图片，自动播放/轮播；
   - 右侧互动栏：作者头像 + 关注按钮、点赞（1624）、评论（118）、收藏（764）、分享（1706）；
   - 左下信息区：`@作者名`、文案（含 #话题）、「展开」；
   - **底部 POI 团购卡**（转化核心）：`📍贵阳市 | 八鲜饺子涮羊肉(...) · 优惠团购`，第二行 `观山湖公园美食人气榜第5名 · 4235人想去`；
   - 左下角「广告」标识（商业内容合规标识）。
3. **底部跳转按钮交互**：POI 卡片整体可点 → 打开团购商品链接（详情/下单页）；本系统替换为「**制作同款**」按钮 → 模板详情页进入制作流程。
4. **个性化推荐数据形态**：基于用户兴趣标签与观看行为（完播/点赞/关注/停留）+ 画像（LBS/时段）加权排序的内容流；千人千面；新用户/游客冷启动用热门内容兜底。

## 二、本系统改造映射

| 抖音元素 | 本系统落地 |
| --- | --- |
| 全屏视频自动播放 | 视频模板卡片 `<video>` 自动播放（muted/loop/playsinline，受 `autoplay` 开关），图片模板显示封面 |
| `@作者名` | 模板名称 `name` |
| POI 卡「优惠团购」 | 价格文案 `pricetxt` + 「制作同款」按钮（`btntxt` 可配） |
| 「4235人想去」 | 「N人制作过」`use_count`（photo_order status=3 真实完成量，官网口径） |
| 团购商品链接 | `hrefurl = url::PRE_URL/h5/photo/template.html?id=<模板id>` |
| 个性化推荐流 | photo_order 画像加权排序；游客/无画像回落热门排序 |

## 三、数据源与画像设计（无表结构变更）

- **候选集**：`photo_template`（aid，status=1，media_type ∈ photo/video；线上样本 39 图 + 2 视频）。
- **画像数据源**：`photo_order`（aid，mid，isdel=0）→ template_id → photo_template.cate_id 聚合 → 分类兴趣权重 `cateWeight[cate_id]=count`；热度 `useCount[template_id]` = photo_order(aid,status=3,isdel=0) 分组计数。
- **评分公式**（PHP 端内存排序，候选 limit 200）：
  - 有画像：`score = 2×cateWeight[cate_id] + 3×ln(1+useCount) + sort×0.01 + rand()×0.5`
  - 无画像/游客（mid=0 或无创作记录）：`score = 3×ln(1+useCount) + sort×0.01 + rand()×0.5`（热门兜底）
  - 随机抖动项保证同画像用户刷新有变化；权重项保证兴趣优先、热度次之、sort 兜底。
- **输出字段**（与 aitpl 统一口径）：`proid/name/pic/pricetxt/pricetype/price/media_type/category/use_count/hrefurl/videosrc`。
- **单一实现**：`AirecommendComponent::recommendRows($aid,$shownum,$mediatype,$mid)` 静态方法，前台渲染（带 mid 个性化）与编辑器画布预览（mid=0 热门排序）共用。

## 四、六落点方案

1. **组件注册**：`designernew.html` 与 `designer_editornew.html` 同步——AI组件分组 `aitpl` 后注册 `airecommend`（navsCopy/navs 两数组）、`edit-*/show-*` ng-template 注册行、载入兜底（shownum/mediatype/btntxt 等默认值）、`getairecommend` 取数函数、addItem 分支。
2. **属性面板**：`tempnew/edit-airecommend.html`（显示数量/内容类型/名称/价格/热度/视频角标/按钮文案/视频自动播放/圆角/组件样式/平台权限）；画布 `temp/show-airecommend.html`（单列大卡片流：封面+角标+名称+热度+价格+制作同款按钮）。
3. **编辑器接口**：`DesignerPage.php api()` 新增 `op=selectairecommend`（shownum/mediatype → 通用推荐预览）。
4. **前台渲染器**：`app/common/render/AirecommendComponent.php`，temp=airecommend 经 System::initpagecontent 自动分派（options 携带 mid/member 实现千人千面），无表结构变更。**类名规则**：initpagecontent 按 `explode('-') + ucfirst` 生成 `AirecommendComponent`（与 Aitpl/Recommend 同风格），不可驼峰混写，否则 Linux 大小写敏感导致 class_exists 失败、组件不被分派。
5. **uniapp 端**：新建 `components/dp-airecommend/dp-airecommend.vue`（单列卡片流+视频自动播放+制作同款跳转），`dp.vue` 与 `dp-tab.vue` 双分发点注册。
6. **纯自动模式**：无手动选择、无筛选联动，面板改动即时重新取数预览。

## 五、验证与部署记录

### 1. 静态检查与 CLI 自测
- `php -l`：AirecommendComponent.php / DesignerPage.php 全部通过。
- CLI 自测（14/14 通过）：画像排序（mid=1 历史创作 8 模板 → 偏好分类居前，无画像回落热门序）、视频过滤（2 条）/图片过滤（10 条）、统一字段输出、params 兜底、非法参数下限保护。画像实证：无画像序 `7,114,85,117,29,12` → 画像序 `85,117,29,114,4,7`（偏好分类 4 新进、非偏好 12 被挤出）。

### 2. 编译部署（2026-12-01）
- 源码同步 uniapp_build/src（\cp -f：dp-airecommend 新目录 + dp.vue/dp-tab.vue 分发）；备份点 `h5_backup_20261201_airec/`（22 入口）。
- H5 编译成功，部署 h5/：index.html + 1~21.html（uniacid sed 替换验证正确、css link 齐全）+ static/assets 覆盖。

### 3. HTTP 全链验证（临时测试页 id=174）
- INSERT ddwx_designerpage id=174（两个 airecommend 组件：mediatype=all shownum=6 + mediatype=video shownum=2，ishome=0 无公开入口）。
- `curl ApiIndex/index?id=174&uniacid=1&aid=1`：all 6 条（免费体验证件照·免费·2人制作过 / 东方古典景致·¥29.9…）、video 2 条（300积分/100积分），params 兜底与 background 合成正常，hrefurl 格式正确。

### 4. 浏览器实测（H5 前台）✅
- **访问方式发现**：uniapp H5 需用 hash 路由 `https://ai.eivie.cn/h5/index.html#/pages/index/index?id=174`；search 参数形式 `?id=174` 不被读取（接口请求 id=0 渲染默认首页）。
- 组件一 all：6 张卡片全部渲染（封面/名称/N人制作过/价格/雾紫胶囊制作同款按钮）；组件二 video：2 张视频卡片均渲染右上角「视频」角标。
- 点击「制作同款」→ 跳转 `https://ai.eivie.cn/h5/photo/template.html?id=7`（免费体验证件照详情页，进入制作流程），与接口 hrefurl 一致。
- 控制台 error 0 条，网络请求全部 200，9/9 图片加载成功；390x844 模拟视口下 rpx 缩放正常。
- 截图：`.qoder/s4_h5_top_mobile390.png`、`.qoder/s5_h5_video_mobile390.png`、`.qoder/s6_h5_jumped.png` 等。

### 5. 编辑器画布验证（部分受阻）
- 浏览器实测被后台登录墙挡住（登录限流封禁中且无凭据），未能画布实证；**未对后台做任何写操作**。
- 已验证的替代保障：双编辑器七落点静态注册（各 10 处 airecommend 引用）、`op=selectairecommend` 接口存在并与前台共用 recommendRows、画布取数字段与前台渲染字段同源一致。建议登录后台按「组件库→AI组件→AI推荐」添加验证（添加后不点保存刷新丢弃）。

### 6. 排查记录：HTTP data 空根因（已修复）
- 现象：id=174 接口返回 params 正确但 data=[]，而 CLI 直调 recommendRows 有数据。
- 根因：初版类名 `AiRecommendComponent` 与 System::initpagecontent 生成的 `AirecommendComponent`（ucfirst 后）大小写不匹配，class_exists 失败致组件未被分派，data 保持原始空数组。
- 修复：文件/类名改为 `AirecommendComponent.php / AirecommendComponent`，同步 DesignerPage.php 静态引用；修复后全链探针 data=6/2、HTTP 验证通过。
- **教训**：新增渲染器类名必须 = ucfirst(temp) + 'Component'，多词 temp 建议用连字符（如 ai-x → AiX）而非驼峰混写。

### 7. videosrc 预留设计
- photo_template 当前无模板级视频资源（视频为用户创作产物 output_video），渲染器输出 `videosrc=''`；uniapp 端 videosrc 非空且 autoplay 开启时卡片内静音循环自动播放，否则封面+角标降级。后台配置示例视频后填入 URL 即自动生效，无需改代码。

### 8. 待办清理
- 临时测试页 id=174 保留供人工验收（h5/index.html#/pages/index/index?id=174），验收后删除：
  `DELETE FROM ddwx_designerpage WHERE id=174;`
