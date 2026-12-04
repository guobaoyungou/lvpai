# AI模板组件对齐商城商品组件：取证存档与改造设计（2026-12-01）

取证目标：后台「设计-页面设计-编辑」（入口 https://ai.eivie.cn/index.php?s=/DesignerPage/editnew/id/136 ）中「商品组件-商城商品」（temp=product）的完整实现链路，作为 AI模板组件（temp=aitpl）补齐来源/商家/分类/分组/排序/数量/分页的参照依据。前序存档：docs/design/2026-11-27-designer-ai-component/README.md（aitpl 组件初始构建，含双编辑器三数组结构铁律）。

## 一、商品组件取证结论

### 1.1 属性面板（tempnew/edit-product.html，568 行）

来源切换（L250-266）：`productfrom` radio——0 手动选择（`{if !$type}` 才显示，选项卡编辑器隐藏手动）/ 1 分组分类 / 2 跟随设备 / 3 主商城授权；切到 1/2/3 均 `ng-change="getgoods(Edit.id)"` 即时拉数据。

自动模式参数结构（L293-499，ng-show="Edit.params.productfrom == '1'"）：
- 所属商家（L296-310，仅会话 `$bid==0` 显示）：select `ng-model="Edit.params.bid"`，选项 `0=自营 / ''=全部 / {foreach $bnlist}`，`ng-change="getgoods(Edit.id)"`
- 商品分类（L311-331）：select `Edit.params.category`，选项 `''=全部分类` + `$clist` 树形二/三级（`&nbsp;` 缩进）
- 商家商品分类（L332-354，仅 `$bid>0`）：`category2`，数据源 `$clist2`（shop_category2）
- 分类多选定制（`$categroy_selmore` 开关）：`categoryseltype` 0 单选/1 多选；多选时 `bidmore[-1]/bidmore[0]/bidmore[id]`、`categorymore[0]/categorymore[id]`、`categorymore2[...]` checkbox，ng-model 绑对象键
- 商品分组（L460-471）：checkbox `Edit.params.group['all']`(所有分组)/`group[0]`(无分组)/`group[{$g.id}]`，数据源 `$glist`（shop_group），均 `ng-change="getgoods"`
- 排序方式（L472-484）：radio `sortby`：sort 默认 / createtimedesc 创建时间↓ / createtime 创建时间↑ / sales 销量 / rand 随机 / juli 距离（定制）
- 显示数量（L485-490）：input `proshownum`，`ng-blur="getgoods(Edit.id)"`
- 分页加载（L491-498）：radio `pagination` 1/0，`ng-change="changePagination(Edit, ...)"`；文案约定：每页 20 个、到达底部上拉触发、**同一页面仅支持一个组件分页、选项卡不支持分页、下方不能有其它组件**

组件库默认参数（designernew.html navsCopy L894 / navs L1108；designer_editornew.html L778 / L950）：`{style:'2',bgmode:'2',bgcolor:'#FFFFFF',probgcolor:'#FFFFFF',showname:'1',showprice:'1',showsales:'1',productfrom:'1',bid,sortby:'sort',proshownum:6,...,quanxian:{all:true},platform:{all:true},mendian:{all:true}}`。旧组件载入兼容：编辑器读取已有页面时对缺省 params 逐项补默认（aitpl 同款机制在 designernew L1265 / editornew L1065）。

### 1.2 编辑器接口（DesignerPage.php api()，op=selectproduct，L713-927）

查询条件：
- `aid` + 上架 raw（status=1 或定时开售 status=2/3 时间窗）+ `ischecked=1` + kw like
- 分类 `$_POST['cid']`：intval 后查子级 `shop_category pid=.cid` → `find_in_set(cid,cid)` 多个 or 括号组合；空 cid 不过滤
- 分组 `$_POST['giddata']`（checkbox 对象序列化）：`all→1=1`、`0→gid is null or gid=''`、具体 id→`find_in_set(gid,gid)`，多个 or；无提交则 `1=1`
- 商家：`input('param.bid')!==''` 时 `bid=bid值`（空串=全部不过滤）；商家登录（会话 bid>0）强制 `bid=bid`
- 排序 `$order`：sort→`sort desc,id desc` / createtimedesc→`createtime desc` / createtime→`createtime` / sales→`sales desc,sort desc` / rand→`rand()`
- 数量：`proshownum` 默认 6，`limit(proshownum)`（编辑器预览不分页）
- 返回字段：`id,bid,name,pic,sell_price,market_price,sales,price_type`（列表直出，前端 getgoods 写入 Edit.data）

### 1.3 前台渲染器（app/common/render/ProductComponent.php，1974 行）

- 分派：formatData 按 productfrom → formatManualData（手动保序）/ formatAutomaticData（自动）
- 手动保序：按 data 项逐条 field 重查（lvprice/库存/权限等会员语境处理），保持装修所选顺序
- 自动查询：bid（params.bid）/分类（含子级 find_in_set 组合）/分组（giddata 同接口语义）/会员 showtj 权限 raw
- 排序（L1090-1094）与接口完全一致；距离排序 field(bid,...) 特殊
- **分页机制（L1162-1197，核心参照）**：
  - `const PAGE_SIZE=20`；`public function paginate($params){ return $this->formatAutomaticData($params); }`（L26-29）
  - formatAutomaticData 内：`$page = input('param.page/d',1)`；`$requestUrl = request()->controller().'/'.request()->action()`；`$enablePagination = version_code>=2710 && in_array($requestUrl,['ApiIndex/index','ApiMy/usercenter','ApiDesigner/getProductList']) && params.pagination=='1'`
  - 开启：`offset=(page-1)*20`，**proshownum 是总量上限**（maxpage=ceil(proshownum/20)，末页取余数，超上限返回空数组）；未开启：page>1 返回空（防重复加载），limit(proshownum)

### 1.4 前台分页消费端（uniapp）

- 分页通用 mixin：uniapp/components/mixins/product-item.mixin.js——mounted 时 `params.pagination=='1' && style!='line'` 注册 `uni.$on('onReachBottom', loadDataList)`；loadDataList `app.post('ApiDesigner/getProductList',{params: this.params, page: this.page+1})` → `dataList.concat(res.data)`，hasMore=res.data.length>0，200ms 防抖（canReachBottom）
- 分页服务端入口：ApiDesigner::getProductList（38 行）——`input('post.params')` 原样回传 `(new ProductComponent(aid,[],$options))->paginate($params)`，version_code>=2710 才生效
- 页面滚动触发：dp 页面 onReachBottom → `uni.$emit('onReachBottom')`

## 二、aitpl 数据模型与现状

### 2.1 数据表（不改表结构）

- `ddwx_photo_template`（AI照片模板，aid=1 现网 119 上架）：`bid` 商户归属、`cate_id` 创作分类外键（photo_category，数据分布 cate 1/3/4）、`category varchar(20)`（引擎旧字符串分类，与本改造无关）、`media_type` photo/video、`price/point_price/charge_mode/sort/status/createtime`；**无分组字段、无 sales 字段**
- `ddwx_photo_theme`（主题模板，现网上架 3 个）：`bid`、`cid varchar(255)`（商品分类 CSV，已废弃表单）、`gid varchar(255)`（**分组 CSV = shop_group**，PhotoTheme.php L169/L172 normalizeIdList 校验 shop_group）、`tag_id` 适合标签、`sales`、`sort/status`；创作分类存关联表
- `ddwx_photo_theme_category`：`theme_id + category_id` 多对多（主题↔创作分类，PhotoTheme.php L316-322 维护，现网 4 行）
- `ddwx_photo_category`（创作分类树）：`pid/name/sort/status/is_recommend/source(manual|nodetool)`，最深 3 级
- `ddwx_shop_group`：商品/主题通用分组表

### 2.2 aitpl 现状（2026-11-27 构建）

- 组件默认 params（两套编辑器 4 处）：`{style:'2',showname:'1',showprice:'1',probgradius:12,aitpltype:'template',aitplsel:{},aitplthemesel:{},aitplfrom:'1',sortby:'sort',proshownum:6,picbgradius:12,...}`
- 面板 edit-aitpl.html（179 行）：内容类型 template/theme、模板来源 0 手动（checkbox tpllist/themelist 多选）/1 全部上架（sortby sort/createtimedesc/createtime/rand + proshownum）、名称/价格开关、卡片圆角/封面圆角、组件样式与平台/范围/门店
- 接口 selectaitpl（DesignerPage.php L928-1003）：手动 ids JSON 按所选序输出；自动 sortby+proshownum；template 字段 `id,name,category,media_type,price,point_price,charge_mode,cover`，theme 另含 base_price/included_count/extra_price + template_count 统计；**无 bid/category/group 过滤、无 sales 排序、无分页**
- 渲染器 AitplComponent.php（141 行）：手动保序重查 / 自动 sortby+proshownum；theme 过滤无内页模板的项；输出统一 `proid/name/pic/price/pricetxt/pricetype/media_type/category/hrefurl`（url:: 协议）
- uniapp dp-aitpl.vue（92 行）：五样式渲染 + 视频角标（无条件显示）+ 空态；直接渲染 props.data，**无分页**

## 三、改造设计（对齐商品组件契约）

### 3.1 参数契约（新增，全部向后兼容缺省兜底）

| 参数 | 类型 | 默认 | 说明 |
|---|---|---|---|
| showvideo | '1'/'0' | '1' | 显示项：视频角标开关（showname/showprice 已有） |
| aitplfrom | 0/1 | 1 | 面板文案 value=1 改「自动跟随」（语义同商品 productfrom） |
| bid | string | '' | 自动模式：''=全部 / 0=自营 / 商户id（template/theme 均有 bid 列） |
| category | string | '' | 自动模式：''=全部 / photo_category 树 id（template 走 cate_id+启用子级；theme 走 photo_theme_category 关联） |
| group | object | {all:true} | 自动模式+theme 专属：all=所有分组 / 0=无分组 / id=shop_group find_in_set；template 无分组字段，面板隐藏该区块 |
| sortby | string | 'sort' | 增补 sales（theme only，template 无 sales 列面板隐藏该选项） |
| proshownum | int | 6 | 自动模式总量上限（分页时=ceil/20 页数语义，同商品） |
| pagination | '1'/'0' | '0' | 分页加载：每页 20，页底上拉；同一页面仅一个组件分页、选项卡不支持（沿商品组件文案） |

### 3.2 编辑器（两套实体同步）

- edit-aitpl.html：显示项区块 + 来源文案 + 自动模式（bid select / category select / 分组 checkbox ng-show theme / sortby 增 sales theme-only / 分页 radio）；数据联动统一 `ng-change="getaitpl(Edit.id)"`
- DesignerPage.php editnew() 与 designer_tab() 新增 assign：`aitplcatelist`（photo_category 树，status=1，含 child 三级）、`aitplbnlist`（business aid+status=1 id,name）、`aitplglist`（shop_group，aid）——商品组件的 $clist/$bnlist/$glist 在编辑器页面并未 assign（历史缺省），aitpl 用独立前缀变量避免干扰
- getaitpl JS（designernew L1981 / designer_editornew L1593）：data 增加 `bid/category/group` 透传（jQuery 嵌套对象序列化为 group[all]=true 风格，与商品 giddata 同构）
- 默认参数与载入兼容兜底各 2 文件同步补 showvideo/bid/category/group/pagination

### 3.3 接口 op=selectaitpl 扩展（编辑器预览）

自动模式新增：bid 过滤（`param.bid!==''` 才加）、category 过滤（template：cate_id IN [本类+启用子级栈展开，照抄 ApiPhoto::templates L141-151]；theme：photo_theme_category category_id IN [...] → theme_id 集合）、group 过滤（theme find_in_set 组合，all/0/id 语义同商品 giddata）、sortby 增 sales（`sales desc,sort desc`，仅 theme 查询）。手动模式不变。theme 保留会话 bid 强制（`where('bid',bid)`）。

### 3.4 前台渲染与分页

- AitplComponent::formatParams 兜底新参数；formatData 自动模式同接口过滤口径
- 新增 `public function paginate($params)`（同 ProductComponent 模式）；formatAutomaticData 支持 `input('param.page/d')` 分页：PAGE_SIZE=20、白名单 `ApiIndex/index` + `ApiDesigner/getAitplList` + version_code>=2710 + params.pagination=='1'；proshownum 总量上限；未开分页 page>1 返回空
- ApiDesigner::getAitplList：参照 getProductList，`input('post.params')` → `(new AitplComponent(aid,[],[]))->paginate($params)`
- dp-aitpl.vue：内部 dataList（watch props.data 同步）+ pagination=='1' 时 `uni.$on('onReachBottom')` 上拉 `app.post('ApiDesigner/getAitplList',{params,page})` concat + hasMore/防抖；视频角标受 params.showvideo 控制；手动模式分页无效（后端 formatData 手动分支不分页，前端 pagination 参数对手动数据直接忽略加载）

### 3.5 部署

uniapp_build 流程：`\cp -f` 同步 src → `rm -rf dist && NODE_OPTIONS=--max_old_space_size=8192 npm run build:h5` → index.html + 1~21.html sed uniacid → static/assets 覆盖（回滚点 h5_backup_20261127）。

## 四、实施记录（2026-12-01）

### 4.1 改动文件清单

| 文件 | 改动 |
|---|---|
| app/view/designer_page/tempnew/edit-aitpl.html（179→247行） | 来源文案改「自动跟随」；自动模式补所属商家 select（`{if $bid==0}`）、模板分类 select（$aitplcatelist 三级树缩进）、模板分组 checkbox（ng-show theme，group['all']/group[0]/$aitplglist）、sortby 增 sales（ng-show theme）、分页加载 radio（pagination 1/0）；showprice 后新增视频角标 showvideo radio；自动模式字段均 `ng-change="getaitpl(Edit.id)"` |
| app/view/designer_page/temp/show-aitpl.html | 三处样式（123排/横滑/瀑布流）视频角标加 `&& Item.params.showvideo != '0'` |
| app/controller/DesignerPage.php（+74行） | 新增 `assignAitplPanelData()`（aitplcatelist/aitplbnlist/aitplglist，editnew 与 designer_tab 共用）与 `getAitplCateIds()`（photo_category 栈式展开）；editnew()/designer_tab() 各插入调用；selectaitpl 自动模式补 bid/category/group 过滤与 sales 排序（手动模式与老参数调用完全不受影响） |
| app/common/render/AitplComponent.php（141→289行） | PAGE_SIZE=20 + `paginate()`；formatParams 兜底 showvideo/bid/category/group/pagination；自动模式拆为 `formatAutomaticData()`（过滤+排序+分页，与商品组件同口径）+ `formatAitplRows()`（原 theme 统计/封面/价格文案格式化抽取共用）+ `getCateIds()`；手动保序逻辑不变 |
| app/controller/ApiDesigner.php（+22行） | 新增 `getAitplList()`：version_code>=2710 时 `input('post.params')` → AitplComponent::paginate（与 getProductList 同构） |
| designernew.html / designer_editornew.html（各 4 处） | ①aitpl 默认参数×2 处补 `showvideo:'1',bid:'',category:'',group:{'all':true},pagination:'0'` ②载入兼容兜底补 5 行缺省回填 ③getaitpl data 补传 bid/category/group |
| uniapp/components/dp-aitpl/dp-aitpl.vue（92→151行） | dataList 内部化（data+watch props.data 同步并重置 page/hasMore）；mounted `params.pagination=='1' && aitplfrom=='1'` 注册 `uni.$on('onReachBottom')` → `app.post('ApiDesigner/getAitplList',{params,page+1})` concat，hasMore/200ms 防抖与 product-item.mixin 同模式；三处视频角标受 `params.showvideo!='0'` 控制；classify.vue 复用场景无 pagination 参数自动不启用分页 |

### 4.2 部署与验证

- `php -l`：DesignerPage.php / AitplComponent.php / ApiDesigner.php 全部通过
- CLI 渲染器自测 15/15 PASS（sudo -u www 临时脚本，跑完即删）：template 默认/​bid=0 过滤（23条精确匹配）/分类含子级展开（1→1,2,3,4,36,37,38）/theme group=all、group=0/sales 排序/photo_theme_category 关联/分页 20→3→0→0（proshownum=50 总量上限+maxpage）/未开分页 page=2 空/白名单 ApiIndex/index 生效/version_code=2640 不分页/手动保序回归
- 面板模板渲染自测 16/16 PASS：assign 三新变量后 View::fetch('designer_page/tempnew/edit-aitpl') 全字段渲染 + 分类树子级/商家/分组真实数据抽查
- getAitplCateIds 反射自测 PASS（1→7个含子级，0→空）
- selectaitpl HTTP 验证返回 302（后台登录鉴权，预期）；无登录态跳过，其查询口径与已验证的渲染器同源
- H5 编译：同步 dp-aitpl.vue → uniapp_build `npm run build:h5` → 部署 index.html + 1~21.html（sed uniacid）+ assets/static 覆盖

### 4.3 已知约定与注意

- theme 编辑器预览保留会话 bid 强制（`where('bid',bid)`），面板 bid 筛选与之取交集：平台管理员选其它商户 bid 时主题结果为空，语义符合预期
- photo_template 无分组/销量字段：分组区块与 sales 选项面板仅 theme 显示（ng-show），接口/渲染器仅 theme 查询应用该条件，template 传参安全忽略
- 分页约定沿商品组件：同一页面仅一个组件分页加载、选项卡不支持、组件下方不能有其它组件（面板文案已带）
- dp-aitpl destroyed 时 `uni.$off('onReachBottom')`（与商品 mixin 同款约定）

## 五、封面不显示回归修复（2026-12-01 下午）

### 5.1 现象与根因

「AI模板」组件五种样式（单排/双排/三排/横滑/瀑布流）封面空白、名称价格正常。排查结论（两个独立缺陷叠加）：

1. **编辑器画布/预览封面空（主根因）**：`photo_theme.cover` 列在「主题封面自动取关联模板封面」改造后已废弃为空，`editnew()` 的 themelist 已同步改用 `fillThemeCovers()` 回填，但 **selectaitpl（自动跟随画布取数）漏改**——`$row['pic'] = cover ? ... : ''` 直接落空。
2. **预览页组件整体空白（伴生缺陷）**：`preview.html` 的 `text/ng-template` 内联清单缺 `show-aitpl.html`（上轮只同步了 designernew/designer_editornew），ng-include 缓存未命中后发起相对路径请求 `/show-aitpl.html` → 404（nginx error log 可证）。

### 5.2 修复内容

| 文件 | 改动 |
|---|---|
| app/controller/DesignerPage.php | selectaitpl theme 分支查询后补 `$rows = $this->fillThemeCovers($rows);`（复用 editnew 同口径回填，含 photo+单图+上架+cover非空过滤与 t.bid=th.bid 校验） |
| app/view/designer_page/preview.html | show-product.html 后补 `<script type="text/ng-template" id="show-aitpl.html">{include file="designer_page/temp/show-aitpl"}</script>` |
| 运维 | runtime/log、runtime/cache、runtime/session、runtime/temp 下当日 CLI(root) 产生的属主残留批量 chown www（TP6 File 日志以 rename 落盘，目录 root 属主会静默断掉异常日志通道） |

### 5.3 验证结论

- 模拟管理员会话 + `Accept: application/json`（模拟编辑器 `$.ajax dataType:'json'`）POST selectaitpl type=theme → 200，三主题 pic 全部为完整 URL
- editnew 页 pagedata 内嵌 aitpl 组件 pic 共 6 处（pagedata 序列化两份）全部完整 URL、零空值
- preview 页 `id="show-aitpl.html"` 内联计数 = 1
- Browser 实测：分类页五样式逐一切换封面全部正常、首页 diy 组件三卡片封面正常（国风粉色婚纱礼服/测试2/测试3 与服务端数据一致）、两页 132+62 个请求全部 200、控制台无报错
- **uniapp 端无需改动**（dp-aitpl dataList/watch/pic 绑定与 classify 的 `pic←cover` 映射均无回归，classify 数据源 ApiPhoto/templates 输出的 cover 本就是完整 URL），故未重编译 H5，线上产物保持 2740 版本

### 5.4 调试经验（防复发）

- TP6 控制器返回裸数组时按请求 `Accept` 头自动选择 json/html 包装：无 json Accept 的 curl/直接 POST 会以 `variable type error： array` 500（`Dispatch::autoResponse`），模拟编辑器 AJAX 必须带 json Accept
- 给业务代码插临时调试桩时必须**保留原语句**（本次 M4 桩曾误将 fillThemeCovers 调用行整行替换为桩，制造了「CLI 有图、HTTP 无图」的假环境差异，排查耗时可归因于此）

