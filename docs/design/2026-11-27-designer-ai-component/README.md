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
