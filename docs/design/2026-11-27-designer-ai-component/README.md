# 页面设计「商品组件」取证存档（2026-11-27）

取证目标：后台「设计-页面设计-编辑」组件面板中的「商品组件(12)」分组，作为新增「AI组件/AI模板」组件的参照。
编辑器入口：https://ai.eivie.cn/index.php?s=/DesignerPage/editnew/id/136

## 一、组件数据全链路

```
后台编辑器（AngularJS）
  designernew.html
    ├─ 组件库分组定义（L838-890）：{subletName:'商品组件',children:[{id:'product',name:'商城商品',params:{...},data:[],logo_icon:'...'}]}
    ├─ 画布预览：ng-include="'show-'+page.temp+'.html'"（temp/show-*.html）
    ├─ 属性面板：ng-include="'edit-'+Edit.temp+'.html'"（ng-template 注册于 L413-488，实体在 tempnew/edit-*.html）
    └─ 控制器 JS：designer_editornew.html
         ├─ $scope.getgoods(Mid)（L1513）：POST DesignerPage/api/op=selectproduct → m.data=[{id:Gid,pic,proid,name,market_price,sell_price,sales,...}]
         └─ $scope.addGood/delGood/upItemChild：iframe 弹窗选择商品（ShopProduct/chooseproduct）

后台接口
  DesignerPage.php api()（L626 起）：if(input('param.op')=='selectproduct'){...return $result;}（L631-843）
    按分类/分组/排序/数量查 shop_product 上架商品

保存
  editnew.html pagesave()：$.post(op:'save', content=geteditordata().datainfo, pageinfo)
  → ddwx_designerpage.content

前台渲染（关键发现）
  ApiIndex/index → System::initpagecontent（app/common/System.php L397 起）
    逐组件分派渲染器：temp 转大驼峰 → app\common\render\{ComponentName}Component（L4797-4808）
    如 product → ProductComponent；aitpl → AitplComponent
  app/common/render/AbstractComponent.php（契约）：
    render() = formatParams(params) + formatData(data,params) → array_merge
    ArrayAccess 访问 $this['aid']/$this['sysset']/$this['member'] 等
  输出 pagecontent JSON → uniapp <dp :pagecontent> 分发渲染
```

## 二、商品组件关键格式（参照契约）

1. 组件库项（designernew.html L841）：
   {id:'product',name:'商城商品',params:{style:'2',bgmode:'2',bgcolor:'#FFFFFF',probgcolor:'#FFFFFF',showname:'1',showprice:'1',showsales:'1',productfrom:'1',bid,sortby:'sort',proshownum:6,margin_x:'0',margin_y:'0',padding_x:'8',padding_y:'8',quanxian:{'all':true},'platform':{'all':true},'mendian':{'all':true},mendian_sort:'sort'},data:[],logo_icon:'...'}

2. data 项（getgoods 写入）：{id:'G'+时间戳+随机, proid, pic, name, market_price, sell_price, sales, ...}

3. 属性面板范式（tempnew/edit-product.html）：
   - 通用 include：designer_page/common/edit-background、edit-plugin-mendian、edit-shop-title/name/price/sales/cart-button
   - 样式 radio ng-model="Edit.params.style"、slider 边距、颜色 colorpicker
   - 手动选择：ng-repeat="good in Edit.data" + delGood/upItemChild/addGood
   - 自动跟随：select bid/category/group + sortby radio + proshownum input + ng-change="getgoods(Edit.id)"
   - 底部固定：显示平台/显示范围/门店 include（platform/quanxian/mendian 参数）

4. 画布预览范式（temp/show-product.html）：dsn-mod 容器 + ng-style renderBackground/margin/padding/borderradius + ng-repeat item 卡片

## 三、AI 模板组件（temp='aitpl'）实现落点

| 落点 | 文件 | 动作 |
|---|---|---|
| 组件库分组 | app/view/designer_page/designernew.html | 「商品组件」后新增 {subletName:'AI组件',children:[{id:'aitpl',...}]} |
| ng-template 注册 | 同上 L430/L488 附近 | edit-aitpl.html / show-aitpl.html 注册行 |
| 属性面板 | app/view/designer_page/tempnew/edit-aitpl.html | 新建（模板来源/样式/显示项/组件样式） |
| 画布预览 | app/view/designer_page/temp/show-aitpl.html | 新建 |
| 编辑器数据拉取 | app/view/designer_page/designer_editornew.html | $scope.getaitpl → op=selectaitpl |
| 编辑器接口 | app/controller/DesignerPage.php api() | 新增 op=selectaitpl（查 ddwx_photo_template） |
| 前台数据渲染器 | app/common/render/AitplComponent.php | 新建（手动 data 按 proid 重查 / 自动按 sortby+proshownum 拉） |
| uniapp 渲染端 | uniapp/components/dp-aitpl/dp-aitpl.vue + components/dp/dp.vue 分发 | 新建（需 HBuilderX 编译生效） |

photo_template 表（ddwx_photo_template，aid=1 现有 16 个上架模板）：
id,name,category,media_type,price,point_price,charge_mode,cover,status,sort
封面相对路径如 upload/1/xxx；详情页 https://ai.eivie.cn/h5/photo/template.html?id=<id>

## 四、存档文件清单

- ref-edit-product.html：商品组件属性面板原样存档
- ref-show-product.html：商品组件画布预览原样存档
- ref-AbstractComponent.php：渲染器基类契约原样存档

## 五、实施与验证结果（2026-11-27）

全部落点已实施完成：
1. designernew.html：AI组件分组（商品组件后）+ edit-aitpl/show-aitpl ng-template 注册 + $scope.tpllist 注入
2. tempnew/edit-aitpl.html：属性面板（模板来源/样式/名称价格/圆角/组件样式/平台范围门店）
3. temp/show-aitpl.html：画布预览（1/2/3排卡片 + 视频角标 + 雾紫价格）
4. designer_editornew.html：$scope.getaitpl（参照 getgoods，POST op=selectaitpl）
5. DesignerPage.php：editnew() assign tpllist + api() op=selectaitpl（ids 手动/自动排序两模式）
6. app/common/render/AitplComponent.php：前台渲染器（手动按 proid 保序重查/自动按 sortby+proshownum）
7. uniapp/components/dp-aitpl/dp-aitpl.vue + dp.vue 分发（需 HBuilderX 编译生效）

验证结论（真实接口链路）：
- 自动模式：ApiIndex/index?id=测试页 → aitpl 块 dataCount=6，proid/pic(全URL)/pricetxt(免费/¥9.9/300积分)/pricetype/hrefurl(url::协议) 全部正确
- 手动模式：data=[{proid:1},{proid:12}] → 按所选顺序输出 2 项，字段正确
- php -l 全部通过；测试数据已清理
- 期间发现 #136 首页 content 被管理员后台保存为仅 search+tab 两块（装修中间态），未回滚；5 块版备份留存 ot/dp136_backup_5blocks_20261127.json

## 六、选项卡编辑器同步（2026-11-27 补充）

「设置选项卡内容」弹窗（DesignerPage/designer_tab → designer_tab.html → include designer_editornew.html）是**独立编辑器实体**，与主编辑器（editnew → designernew.html）结构相同但互不共用。同步改动：
- designer_editornew.html：navsCopy 加「AI组件」分组（L777）+ edit/show-aitpl ng-template 注册（L360/L407）+ $scope.tpllist 注入（L1061）+ $scope.getaitpl（L1584）
- 主编辑器 designernew.html：补 $scope.getaitpl（L1972，此前遗漏）
- DesignerPage.php：designer_tab() 注入 tpllist（L307-313）

两套编辑器各 5 个关键落点（分组/双注册/tpllist注入/getaitpl）均已验证齐备。经验：新增页面设计组件时，主编辑器与选项卡编辑器两套实体都要同步落点。

## 七、「组件放不进画布」修复（2026-11-27 补充）

根因：编辑器是**三数组结构**——navsCopy（面板渲染）、navs（addItem 查找源）、（分组定义本身）。初版只把 aitpl 加进了 navsCopy 分组，面板能看到「AI模板」但 addItem 遍历 $scope.navs 时 `n.id=='aitpl'` 永不匹配 → 点击/拖拽（drop→addItem）均无反应。

修复（两套编辑器各 2 处）：
- designernew.html / designer_editornew.html 的 $scope.navs 平铺数组：product 行后补 aitpl 定义（无 logo_icon，格式同 navs 其他项；置于 ModuleProduct+ShopProduct 权限块内，权限跟随商品）
- 两文件 addItem 初始化分支补 `if(Nid=='aitpl'){ $scope.getaitpl(newitem.id); }`——拖入后自动拉模板数据

验证：每文件 6 类落点齐备（navsCopy 分组 / navs 平铺 / edit-show 双注册 / tpllist 注入 / getaitpl / addItem 分支）。

## 八、样式扩展：横排滑动 / 瀑布流 / 封面圆角（2026-11-27 补充）

- style=4 横排滑动：flex nowrap + overflow-x:auto，卡片宽 45%（一屏约两个）
- style=5 瀑布流：编辑器预览用 CSS columns 双列；uniapp 端 computed 奇偶双列分列 + 封面 mode=widthFix 自适应高度（真瀑布：封面比例不同时呈现高低差）
- 新参数 picbgradius 封面圆角（0-50px，默认 12）：独立于卡片圆角 probgradius，作用于封面图
- 落点：edit-aitpl.html（radio+slider）/ show-aitpl.html（三段布局）/ 两编辑器 navs+navsCopy 默认参数 / AitplComponent.formatParams 兜底 / dp-aitpl.vue
- 经验：SearchReplace 替换长行时 new_text 必须携带完整尾段，否则行尾被截断导致 JS 语法损坏

## 九、服务器端 uniapp H5 编译环境（2026-11-27 搭建成功）

结论：**服务器可直接编译**，无需本地 HBuilderX。工程：`/home/www/ai.eivie.cn/uniapp_build/`
- 运行时：dnf 装的 nodejs 16.20.2 + npm 8.19.4（uniapp vue2 编译器兼容线）
- 编译器：@dcloudio 全家桶 `2.0.2-4080720251210002`（408=HBuilderX4.8 同代 webpack4/postcss7 线；503 线已迁 postcss8 不兼容 vue-cli4）
- 工程结构：src/=uniapp 源码**实际目录复制**（软链会导致 pages 解析残缺，只出 2 个 js）、public/index.html=入口模板（uniacid=1+siteroot 脚本，manifest 默认模板查找路径）、babel.config.js/postcss.config.js
- 关键锁定：vue=2.6.14 精确版（^ 会升 2.7 导致编译器不匹配）、postcss@7.0.39 顶层锁（npm 树提升到 8 会让 uni 插件报错）
- 补装依赖（全部 --legacy-peer-deps）：html-webpack-plugin@3.2.0、webpack@4.46.0、copy-webpack-plugin@5.1.2、cache-loader@4.1.0、thread-loader、babel-loader@8、url/file/css/postcss-loader、mini-css-extract-plugin、optimize-css-assets、terser-webpack-plugin@2、autoprefixer@9、less+less-loader@7
- 命令：`cd uniapp_build && NODE_OPTIONS=--max_old_space_size=8192 npm run build:h5`（约 13 分钟，1078 chunk/73M）
- 部署：dist/build/h5/index.html 覆盖 h5/index.html；sed 替换 uniacid 生成 1.html~21.html（App.vue 从文件名解析 aid）；static/pagesExt 覆盖（旧 hash js 残留无冲突）
- 回滚点：h5_backup_20261127/（22 个入口 html）

## 十、2026-11-27 晚：服务器编译上线排障三连环（H5 首页打不开）

用户反馈首页「连接服务器超时，点击屏幕重试」。浏览器实测定位，连续修复三个问题后全链路打通：

### 问题1：wxParseTemplate0.vue 条件编译语法错误（首页 JS 崩溃）
- `// #ifdef APP-PLUS | H5`（单竖线）不被 uni 预处理识别 → H5 端 import 块被静默剔除 → `wxParseTemplate is not defined` → 首页组件链求值崩溃 → uni 显示异步加载失败页（即「连接服务器超时」文案）
- 修复：还原为无条件 `import wxParseTemplate from './wxParseTemplate1'` + `name: 'wxParseTemplate0'`（与递归链 1→2→…一致）
- 教训：条件编译写错不报编译错误，只在运行时炸；单竖线非法，多平台用 `||`

### 问题2：siteinfo.js 固化原厂域名（接口 CORS 拦截）
- 原厂源码 `siteinfo.js` 写死 `siteroot:"https://v2.diandashop.com"` → App.vue L85 `pre_url=siteInfo.siteroot` → 接口全打到原厂 IP（49.232.161.5）→ 405/CORS
- 原厂正式产物是改造过的：`{uniacid:uniacid,siteroot:siteroot}` 读 window 全局（html 注入同域值）
- 修复：siteinfo.js 改为条件编译——H5 端读 `window.uniacid/window.siteroot`（html 注入，多租户入口兼容），`#ifndef H5` 端静态指向 `https://ai.eivie.cn`

### 问题3：dp-tab.vue 缺 aitpl 渲染分支（选项卡内容空白）
- uniapp 端与编辑器同构的「双分发点」：页面级 `dp.vue`（已有 aitpl）与选项卡内容 `dp-tab.vue`（42 种模块分支，缺 aitpl）
- 修复：dp-tab.vue pictures 分支后补 `<block v-if="setData.temp=='aitpl'"><dp-aitpl .../></block>`（easycom 自动注册）

### 终验（浏览器实测）
推荐选项卡 16 张 AI模板卡片瀑布流渲染（封面圆角、标题、视频角标）→ 点击跳 `/h5/photo/template.html?id=N` 详情页完整 → 控制台零报错 → 接口全同域 200。

## 十一、补充：全局样式表引用缺失（样式不完整）

用户反馈「样式没有加载完整」。排查：CLI 编译产物生成 static/index.css（95K，与原厂 index.2da1efab.css 同规模，文件名固定无 hash），但 html-webpack-plugin 未自动注入 stylesheet link → 全局样式全丢。

修复（双管齐下）：
1. 立即生效：sed 对 h5/index.html 与 1~21.html 在 </head> 前注入 `<link rel=stylesheet href=./static/index.css>`
2. 治本：uniapp_build/public/index.html 与 src/index.html 模板 head 手写该 link（CLI 编译器不自动注入 CSS，模板必须显式引用）
- 终验：index.css 200/95K 加载，搜索框/选项卡紫色选中态(#8B7BC7)/瀑布流卡片/底部导航样式全部完整，控制台零报错
- 附带观察：未登录停留十几秒自动跳登录页，系站点原有业务逻辑，与样式无关

## 十二、补充：移动端右侧溢出（box-sizing 的 H5 端盲区）

用户反馈登录页/会员中心页右侧溢出不适配移动端宽度。浏览器实测（390px 视口）定位：.card_div1/.tel1 等 width:100%+padding 元素实际 404px 超宽，被 body overflow-x:hidden 硬裁剪。

根因：common.css L1-10 早有 view/text/input/image{box-sizing:border-box} 规则，但 **H5 端组件渲染为 uni-xxx 自定义元素，裸标签选择器不匹配**（这些规则仅小程序端生效）→ uni-view 默认 content-box → 100%+padding 叠加超宽。原厂源码长期存在的 H5 盲区（新旧产物同样如此，非编译引入）。

修复：common.css 追加 uni-view/uni-text/uni-image/uni-input/uni-textarea/uni-button/uni-label/uni-icon/uni-picker/uni-video/uni-scroll-view/uni-page-body 的 box-sizing:border-box（把原厂已声明的意图在 H5 端补齐，小程序端行为不变）。

终验（390px 视口遍历扫描）：登录页溢出归零（.card_div1 404→364、.tel1 404→324）、会员中心零溢出、首页双列瀑布流/选项卡/底部导航无回归。

## 十三、补充：「选择链接」弹窗新增 AI创作 分组（2026-11-30）

### 需求
后台「页面设计」→ 组件设置 →「前端链接/选择链接」弹窗中，在「基础功能」与「商品分类」之间新增「AI创作」分组，内含「AI工作台」链接，指向 NodeTool「你想创建什么?」工作台。

### 弹窗三版本确认（关键）
该弹窗有三个视图版本，由控制器分发，改动必须三文件同步：
- [DesignerPage.php](../../../app/controller/DesignerPage.php) `chooseurl()`：`bid != 0` → `chooseurl2.html`；`bid == 0` → 默认 `chooseurl.html`
- `chooseurl3()`：多商户默认底部菜单 → `chooseurl3.html`

### 实现
1. **控制器**（chooseurl() 与 chooseurl3() 各一处）：`View::assign('nodetool_studio_url', \photo\NodeToolClient::newCanvasUrl(aid));` —— URL 为空时模板自动隐藏分组，不写死域名。
2. **三个模板各三处**：
   - 选项卡标题：`{if $nodetool_studio_url}<li id="fe-tab-link-nav-ai">AI创作</li>{/if}`（位于「基础功能」li 之后、「商品分类」li 之前；chooseurl3 为 CRLF 文件且 li 带 `style="padding:0 8px"`）
   - 内容区：AI创作 item 块，按钮 `onclick="chooseLink('ai','{$nodetool_studio_url}','AI工作台')"`（type 参数拼入 jQuery 选择器 `#fe-tab-link-nav-ai`，可传非数字）
   - **chooseLink 外链兼容**（geturl 模式）：新增 `http://`/`https://` 开头判断——外部完整 URL 直接 layer.open 展示链接并 return，避免 `substr(1)` 拼坏 H5 预览地址；正常模式存纯 URL，uniapp App.vue goto 对 https:// 开头有外链分支（H5 端 location.href），无需适配。

### URL 结论（未猜测，代码铁证）
- 生效地址 `https://ai.eivie.cn/editor`，来源链：`config/photo_deploy.php` `PHOTO_NODETOOL_STUDIO_URL` 常量 > `NodeToolClient::STUDIO_PUBLIC_URL`（lp.eivie.cn）> `ddwx_photo_set.nodetool_url`
- `/editor` 为裸新建入口（NodeToolClient L594 注释）：登录态进入引导式创作界面（i18n `heading:"你想创建什么？"`、`intro:"把想法变成图像、视频、应用和工作流"`），未登录落 `/workspace` 列表页（浏览器实测：200 正常渲染，title OTOBot）

### 验证
- **CLI 渲染验证**（无后台登录态的替代）：临时脚本 bootstrap 框架渲染三模板，断言 nav=1/btn=1/URL 内嵌/位置顺序——三模板全部通过：`chooseLink('ai','https://ai.eivie.cn/editor','AI工作台')`，基础功能 < AI创作 < 商品分类。脚本用后已删除。
- 后台弹窗内点击效果需登录态，待用户实测。

### 附带修复
`runtime/temp/` 有 6 个 root 属主编译缓存（历史 CLI 测试残留，如 chooseurl2 的 4e71b4de...），会导致 www 后台渲染重编译写失败——已删除并以 www 身份预热重编译三模板，属主复查归零。

### CLI 渲染验证踩坑记录
- 常量必须 `define` 在 `new App()+initialize()` **之前**：`config/database.php` 会 `include(ROOT_PATH.'config.php')` 读库配置，晚了 → DB 连接空用户名报错
- `initialize()` 会重置 `error_reporting(E_ALL)`，之后需重设屏蔽 E_WARNING/E_NOTICE，否则 CLI 缺变量（PHP 8 Undefined variable = Warning）被转异常
- 模拟 `auth_data` 必须传数组：模板大量 `{if $auth_data=='all' || in_array('Xxx/*',$auth_data)}`，传 `'all'` 字符串遇 in_array 抛 TypeError（既有模板的 `&&`/`||` 优先级瑕疵不触发的前提是 auth_data 为数组或定制开关短路）

### 2026-11-30 晚补充：AI工作台链接目标改为 /chat（聊天工作台直达入口）

用户反馈：只需直达「个人」的聊天工作台，不要落在带工作室卡片/模板中心/最近项目的门户页。

**路由考古**（/app/web/dist/assets/index-BkLDQZZn.js）：
- 前端路由表：`/chat/:thread_id?`（组件 $l）、`/editor`、`/workspace` 等；`/dashboard`、`/welcome` 均硬重定向 `/workspace`
- `$l` 组件逻辑：无 thread_id → `handleViewChange("chats")`（把工作台视图切到聊天）→ 跳 `/workspace` 壳层；有 thread_id → 打开会话后同样落 /workspace
- **聊天视图是 workspace 壳层内的视图（zustand 状态切换），无独立 URL**；workspace 无 ?view/tab 等 query 参数直达机制
- i18n「你想创建什么？」heading、聊天提示词输入框均属 chats 视图

**结论**：`/chat`（无参）是官方唯一的聊天工作台直达 URL，行为等同左侧「创作>聊天」导航项；URL 最终显示 /workspace 是 SPA 壳层设计，界面内容为聊天工作台。

**实现**：
- [NodeToolClient.php](../../../extend/photo/NodeToolClient.php) 新增 `chatUrl($aid)`（与 newCanvasUrl 同款风格，返回 base.'/chat'）；newCanvasUrl（/editor）保留为画布新建备用入口
- [DesignerPage.php](../../../app/controller/DesignerPage.php) 两处 assign 改为 `chatUrl(aid)`；模板零改动（变量名 nodetool_studio_url 保留）
- CLI 渲染验证：三模板按钮均为 `chooseLink('ai','https://ai.eivie.cn/chat','AI工作台')`，旧 /editor 引用清零

## 十四、AI工作台 bare 模式：移动端直达纯聊天工作台（2026-11-30 晚）

### 需求演进
用户要求：点击 AI工作台 只进入「你想创建什么?」聊天界面（居中标题+输入框+技能标签），**不要顶部导航、左侧栏等外壳功能**；且明确「不要改 PC 端，需要构建移动端的」——链接消费场景是手机 H5。

### 方案：容器 dist index.html 注入 bare 模式（带参数才生效，PC 端正常访问零改动）
NodeTool 无原生隐藏外壳参数（考古：主 bundle 无 embedded/hideSidebar；workspace 无 query 直达机制）。在容器 `/app/web/dist/index.html` 的 head 注入 early script + CSS（原文件备份 index.html.bak.bare）：

**触发条件**：URL 含 `bare=1`（AI工作台链接）→ sessionStorage 写 `ot-bare` 标记（刷新保持，关标签页失效）。无标记的任何访问（PC/移动端正常浏览）完全不生效。

**CSS 隐藏**（`html.ot-bare` 下）：`.ot-topbar`（顶栏）、`.workspace-tabbar`（标签栏）、`.ot-sidenav`（侧导航）、`.topbar-burger`（抽屉触发）、`.panel-bottom`/`.panel-bottom-drawer`（底部状态栏「空闲/日志/队列/生成/工作器」）；并把 `--workspace-header-height/content-left/nav-width/drawer-gutter` 归零（覆盖 SPA 内联计算的预留空间）。

**首次进入的状态整理**（仅 bare=1 首次，刷新不动用户会话）：
1. `global-chat-storage.state.lastUsedThreadId = null` —— 不自动恢复上次会话（否则会话消息流盖住新建视图）
2. `workspace-tabs-storage` 活动标签切到 `project-new:new`（新建聊天视图；有该标签只切 activeTabId，无才播种，避免 tabs 全空触发 SPA 挂起）
3. `left-panel-storage.state.panel.isVisible = false` —— 左侧会话抽屉收起
4. `nodetool-onboarding.state.dismissed = true` —— 跳过「开始使用 1/4」引导浮层

### 移动端验证（iframe 390×844 同源模拟，全项通过）
NodeTool 窄视口自动切移动布局（`body.mobile`），bare CSS 同样生效：顶栏/汉堡/标签栏/侧导航/底部状态栏全部不可见，居中「你想创建什么？」+副标题+输入框+技能 chips 正常，URL 重写为 /workspace 不影响 bare 效果。

### 链接与代码
- 链接：`https://ai.eivie.cn/chat?bare=1`（[NodeToolClient::chatUrl](../../../extend/photo/NodeToolClient.php) + 控制器拼 `?bare=1`，chatUrl 空串时不拼，保持 fail-closed）
- 三模板渲染验证：`chooseLink('ai','https://ai.eivie.cn/chat?bare=1','AI工作台')`

### 维护提醒
- bare 注入是容器运行时补丁：重建容器/更新镜像后需重做（原始备份在容器内 index.html.bak.bare；注入脚本见本文档）
- DOM 类名考古依据：`.ot-topbar`/`.ot-sidenav`/`.workspace-tabbar`/`.panel-bottom` 为语义化稳定类名；emotion 的 `css-xxx` hash 类不可依赖
- 未登录用户在 bare 模式下无登录入口（顶栏被隐藏）——目标用户应为已登录 NodeTool 账号的浏览器

## 十五、「创作分类」页面：参照「分类商品」构建（2026-11-30）

### 需求与决策
在「选择链接」弹窗 AI创作 分组下新增「创作分类」链接（参照「基础功能→分类商品」的 `chooseLink(1,'/pagesM/shop/classify','分类商品')` 模式），并构建同名 uniapp 移动端页面。决策（与用户确认）：分类数据源读取后台「创作→创作分类」（零新建后台）；跳转为自定义（按模板直开创作流程）；页面为 uniapp 新页面（服务器编译 H5）。

### 数据链（全部现成，零后台改动）
- 维护入口：后台「创作→创作分类」（Menu.php → PhotoCategory/index），表 `ddwx_photo_category` 树形（pid/icon/tag/wf_count/sort/status，source=manual/nodetool 双来源）
- 分类接口：`ApiPhoto/categories`（免登录）→ `{status:1,data:{categories:[{id,name,child_ids}],locations}}`，一级平铺+后代 id
- 模板接口：`ApiPhoto/templates` POST page/cate_id（一级分类自动含启用子级）/media_type → `data.list`（id/name/media_type/cover（已补 PRE_URL 完整URL）/price/point_price/photo_count/charge_mode（'point'|'money'）/use_count），每页 20 条

### 实现
1. 新页面 [uniapp/pagesM/photo/classify.vue](../../../uniapp/pagesM/photo/classify.vue)：左侧分类导航（全部+categories 一级）+ 右侧模板卡片列表（scroll-view scrolltolower 分页）；卡片含封面（widthFix）/视频 mediatag/名称/价格（charge_mode 分支：point 显示 `N积分`，money 显示 `¥N`）/use_count
2. pages.json pagesM 分包注册 `photo/classify`（标题「创作分类」）
3. 三弹窗同步插入按钮（AI工作台之后）：`<div class="layui-btn layui-btn-primary layui-btn-sm" onclick="chooseLink(1,'/pagesM/photo/classify','创作分类')">创作分类</div>`（chooseurl.html L958；chooseurl2.html 6 tab；chooseurl3.html 为 CRLF 用 python 二进制插入 5 tab）

### 关键踩坑：pre_url 不含 /h5/ 前缀
卡片跳转 `goto url:: pre_url + '/photo/index.html?tpl=' + id` 上线后 404——`app.globalData.pre_url` 是站点根（不含 /h5/），而 h5/photo/index.html 实际位于 /h5/ 下。项目先例（yuyue/order/pay 等 20 处）均为 `pre_url + '/h5/' + ...`，已对齐修复为 `pre_url + '/h5/photo/index.html?tpl=' + item.id` 并重新编译。**uniapp 拼接 H5 静态页外链必须自带 /h5/ 前缀。**

### 验证
- CLI 渲染三弹窗（www 身份常量前置套路）全 PASS，缓存属主无 root 残留
- curl 接口实测：categories 30 个一级分类、templates 19 条数据结构与页面绑定字段吻合
- 浏览器实测两轮：首轮 4/5（跳转 404）→ 修复重编译部署 → 复测 PASS（卡片跳 `/h5/photo/index.html?tpl=7` 直开「猫头音AI照相馆」创作流程，后退恢复正常）

### 部署
uniapp_build 流程两轮（sync src → `rm -rf dist && NODE_OPTIONS=--max_old_space_size=8192 npm run build:h5` → index.html + 21 个租户入口 sed `uniacid=1;→uniacid=N;` + static/assets/pagesExt 覆盖）；主包 hash `index.ed8806fb.js` → `index.45cec0b6.js`，chunk `pagesM-photo-classify.a7ee81a2.js`。static 下旧 hash chunk 残留属正常（hash 文件名 immutable 缓存模式）。

### 维护提醒
- 分类在后台「创作→创作分类」维护即可，C 端页面免登录免发布自动生效
- 新增分类需注意 status 启用位；NodeTool 同步来源（source=nodetool）的分类由引擎侧管理

### 十五·补充：右侧模板列表五样式切换（2026-11-30）

需求：创作分类页右侧模板卡片列表支持样式选择——单排/横排滑动/双排/瀑布流/三排。

实现（零新组件，复用 diy「AI模板」组件 [dp-aitpl](../../../uniapp/components/dp-aitpl/dp-aitpl.vue)，其 style 参数与本需求五样式完全一致：1单排 2双排 3三排 4横排滑动 5瀑布流）：
- classify.vue 右侧列表顶部加样式切换条（5 个按钮，选中态背景 `t('color1')` 主题色）
- 列表区替换为 `<dp-aitpl :params="tplParams" :data="tplData">`（easycom 自动注册）
- computed `tplParams`：style 传 `String(curStyle)`、showname/showprice 开、边距清零（margin_x/y、padding_x/y=0，贴合橱窗页）
- computed `tplData`：ApiPhoto/templates 字段映射（pic←cover、pricetxt←charge_mode 分支 point 积分/money ¥ 或「免费」、hrefurl←`url::pre_url + '/h5/photo/index.html?tpl=' + id`、media_type 透传视频角标）
- URL 参数可选定制初始样式：`/pagesM/photo/classify?style=1~5`（onLoad options.style）
- 复用可行性依据：dp-aitpl 组件内 `@click="goto"` 依赖 main.js `Vue.mixin` 全局注册的 methods.goto（L12 起），对全部组件生效，非 diy 页面同样可用

浏览器实测（桌面窗口 640px 容器等比移动渲染）8/8 PASS：单排 100%/双排 49% 两列/三排 32% 三列/横排滑动 46% 单行 scrollWidth 4195>460 可横滚/瀑布流双列奇偶分列（19 张左 10 右 9）封面自适应高度；瀑布流下点卡片跳 `/h5/photo/index.html?tpl=7` 正常；切换即时生效数据不丢失。

### 十五·补充2：显示方式下拉与默认瀑布流（2026-11-30 晚）

需求迭代：瀑布流设为默认样式；原平铺 5 按钮改为右上角「显示方式」图标按钮 + 下拉选择。

实现（classify.vue）：
- `curStyle` 默认 `5`（瀑布流）；URL 参数 `?style=1~5` 仍可覆盖
- 右上角 `.view-toggle` 白色胶囊：CSS 田字格图标（.grid-icon 4 个 .gi，雾紫 #8B7BC7）+ 当前样式名（data.styleNames 映射）+ ▾ 箭头
- 点击切换 `dropdownOpen`：展开 `.view-dropdown`（5 项，当前项主题色 rgb(139,123,199) + 加粗，absolute right:0 对齐按钮下方，z-index 999）；同时渲染全屏透明 `.view-mask`（fixed z-index 998），点击任意空白处收起
- `pickStyle`：更新 curStyle 后自动收起
- 交互细节：view-bar 不设 z-index（避免创建 stacking context 导致下拉被遮罩盖住——mask z998 在外层、dropdown z999 在 view-bar 内参与全局比较才能压过 mask）

浏览器实测 6/6 PASS（截图证据 .qoder/verify_display_mode_0*.png）：默认瀑布流双列（左10右9）；下拉展开/主题色高亮/右对齐；单排↔横排滑动↔瀑布流切换即点即生效并收起；点遮罩收起不误触发；分类导航刷新正常；控制台无站点报错。
