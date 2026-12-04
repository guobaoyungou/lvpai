#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
形象照主题模板预置脚本生成器（12 行业 × 4 职业 × 6 风格 = 48 主题 / 288 风格模板）
结构：一级「Ai照相馆」(id=1) → 二级「形象照」→ 三级=行业 → 主题=职业 → photo_theme_template=风格模板
输出：install/photo_portrait_theme_preset.sql（幂等，可重复执行）
字段顺序：职业, 主题说明, 正装, 休闲商务装, 影棚背景, 工作场景, 工作短名, 全身场景, 互动场景, 互动短名, 特写细节, 休闲场景
"""
import json, sys

WF = '754b4b3e05f84b37a60289f12bf58608'   # 与 578 个写真模板同款 kie 保脸图生图工作流
BASE_PRICE, INCLUDED, EXTRA, TPL_PRICE = '29.90', 3, '9.90', '29.90'

INDUSTRIES = [
('金融投资', [
 ('银行柜员','厅堂柜台与智能服务区多场景，传递稳妥亲切的金融服务气质，适合银行、信用社柜员与大堂经理。',
  '藏蓝色西装马甲套装搭配白衬衫与丝巾领带，胸前佩戴银行工牌','浅蓝商务衬衫，无外套','中性灰',
  '站在银行营业厅智能柜台后，单手轻托业务凭单，身侧是叫号屏与受理窗口','厅堂受理',
  '站在营业厅智能服务区旁，单手抱文件夹，身后是开阔的自助设备区','自助区立姿',
  '在理财室与客户并肩而坐，手指轻点平板上的收益曲线图','客户答疑',
  '工牌、袖扣与胸前丝巾的细节清晰可见','咖啡厅卡座，桌面摊开一份财务报表'),
 ('理财顾问','会客室与落地窗场景，突出可信赖的资产配置专家形象，适合理财、财富管理与私行顾问。',
  '烟灰色三件套西装搭配真丝领带与简约金属胸针','针织衫搭配休闲西裤','浅米白',
  '坐在会客室长桌前展开资产配置图表，一手轻握钢笔','方案讲解',
  '立于落地窗前手持平板，城市天际线在身后虚化','窗边洽谈',
  '与起身迎客的客户握手，桌面摆着计划书与咖啡杯','握手成交',
  '腕表、袖扣与领带结的近景细节','沙发区与客户对坐交谈，姿态放松'),
 ('保险经纪','计划书与家庭访谈场景，塑造有温度的风险规划顾问形象，适合保险经纪与理赔顾问。',
  '藏青色修身西装搭配白衬衫，胸前别企业徽章','浅色衬衫搭配针织开衫','暖灰',
  '在洽谈室打开保险计划书文件夹，手指点在保障责任页','计划书讲解',
  '立于公司形象墙前双手抱文件夹，身姿挺拔','形象墙立姿',
  '向一家三口客户讲解保单条款，客户频频点头','家庭访谈',
  '钢笔与计划书封面的细节特写','客户家中客厅，蹲身与孩子平视交流'),
 ('基金分析师','多屏行情与交易大厅场景，凸显理性敏锐的投研气质，适合分析师、研究员与交易员。',
  '深色西装不打领带，内搭浅色衬衫，袖口微卷','深色高领毛衣','冷灰蓝',
  '坐在多屏行情显示器前回身看向镜头，屏幕满是K线与数据','多屏研判',
  '立于交易大厅数据大屏前，单手插袋，大屏数字映出纵深','大屏前立姿',
  '与团队围坐屏幕前讨论仓位，一人手指曲线','投研讨论',
  '镜片反光与屏幕数据交织的近景','白板前手绘趋势线，马克笔在手'),
]),
('教育培训', [
 ('中小学教师','讲台、板书与校园走廊场景，端庄亲和的师长形象，适合在职教师与师范求职。',
  '素色衬衫搭配针织衫或西装外套，胸前别校徽','休闲西装外套搭配T恤','浅杏色',
  '站在教室讲台前，一手持课本一手轻搭粉笔盒，身后是板书黑板','讲台授课',
  '抱着教材立于教学楼走廊，身后教室门窗纵深排开','走廊抱书',
  '俯身在课桌旁为学生讲解习题，学生抬笔聆听','俯身答疑',
  '黑板板书与粉笔灰细节映在脸侧','操场边与学生同坐台阶，笑容明亮'),
 ('高校讲师','阶梯教室与研究室场景，沉稳的学者气质，适合高校教师、讲师与硕博求职。',
  '深灰西装外套搭配衬衫，无领带，手持激光笔','高领毛衣搭配衬衫','中性灰',
  '在大学阶梯教室讲台中央，一手扶讲稿一手指向投影','阶梯教室',
  '立于学院公告栏与书架之间，臂弯夹着讲义','书架立姿',
  '与课题组学生围坐讨论论文，手指点在图表上','课题研讨',
  '眼镜片与讲义页码的近景细节','研究室白板前写下公式，笔尖特写'),
 ('课程顾问','咨询室与校区形象墙场景，专业又亲切的规划师形象，适合课程顾问与学规师。',
  '藏青修身职业套装搭配丝巾与胸牌','浅色衬衫搭配半裙','暖白',
  '在咨询室打开课程表向家长介绍排课安排','课程规划',
  '立于校区形象墙前双手交叠，身后是学员照片墙','形象墙立姿',
  '与家长和孩子并坐，指着测评报告沟通学习规划','三方沟通',
  '宣传册页与胸牌细节特写','校区图书馆一角，随手抽出课程手册'),
 ('学前教育教师','明亮柔和的教室与户外场景，温暖有耐心的启蒙者形象，适合幼师与托育从业者。',
  '明亮色系衬衫搭配同色围裙，口袋插卡通贴纸','运动休闲套装搭配帆布鞋','浅鹅黄',
  '在幼儿园教室蹲在彩色的手工桌旁，举起孩子的剪纸作品','手工课堂',
  '立于教室门口微微躬身迎接，身后是环创墙饰','门口迎园',
  '带着几个孩子搭积木，指尖轻扶积木塔','带玩搭建',
  '彩色手工、贴纸与儿童画笔的细节特写','户外活动草坪，与孩子一起蹲看盆栽'),
]),
('医疗健康', [
 ('临床医生','诊室、阅片与病区场景，专业可靠的医师形象，适合临床医师与规培生。',
  '白大褂内搭刷手服，胸前挂听诊器并别医师胸牌','白大褂敞开内搭衬衫','冷白',
  '坐在诊室办公桌后举着CT片细看，桌面摆着病历与笔','诊室阅片',
  '立于医院走廊，单手推查房车，背景是导视牌与灯光','走廊查房',
  '在病床边与患者及家属沟通病情，手指向监护仪','床旁沟通',
  '听诊器与胸牌细节贴近画面','办公室书架前翻看医学教材'),
 ('护理人员','护士站与病房场景，温柔细致的护理形象，适合护士、护理员与护理专业学生。',
  '浅蓝护士服搭配护士帽与胸牌，手持病历夹','浅粉护士制服','浅蓝',
  '在护士站整理药品车，一手核对药杯','护士站备药',
  '立于病区走廊中央双手抱病历夹，走廊纵深延伸','走廊立姿',
  '在病床边为患者测量血压，神情专注温和','床旁测量',
  '输液器刻度与手套细节特写','花园式康复区与患者并肩散步'),
 ('药剂师','药房与调剂台场景，严谨规范的药学形象，适合药师与药学技术人员。',
  '白大褂搭配一次性手套与药师胸牌','白大褂内搭浅色衬衫','冷白',
  '在药房货架前取药核对，手持药盒看向标签','货架核对',
  '立于发药窗口内单手托药盒，身后是整齐药架','窗口发药',
  '向患者说明用药剂量，手指点在药盒说明上','用药交代',
  '药瓶标签与调剂秤的细节特写','中药柜前抓取饮片，木格抽屉背景'),
 ('康复理疗师','训练室与理疗床场景，有力量与信任感的康复形象，适合康复治疗师与理疗师。',
  '浅蓝刷手服搭配工作证，肩搭治疗巾','运动速干上衣','浅青灰',
  '在康复训练室扶着平行杠指导患者迈步','平行杠训练',
  '立于理疗床旁单手抱筋膜球，身后是训练器械','器械区立姿',
  '双手辅助患者做肩关节拉伸，动作专业稳定','手法治疗',
  '治疗带与双手施力细节特写','泳池康复区边蹲身讲解浮力训练'),
]),
('法律合规', [
 ('执业律师','律所书架、法庭走廊与会谈场景，沉稳可信赖的法律形象，适合律师与法学生求职。',
  '炭黑西装搭配白衬衫与深色领带，手持法律法典','无领带深色西装','中性灰',
  '在律所图书馆书架前翻开厚重法典，目光坚定','书架阅卷',
  '立于法庭走廊立柱之间，单手提公文包','走廊提包',
  '与团队在会议室翻阅案卷，手指点在条款上','案卷合议',
  '法典书脊与钢笔笔尖细节特写','咖啡馆卡座摊开材料讨论案情'),
 ('法务专员','办公桌与合同评审场景，严谨内敛的企业法务形象，适合法务、合规与风控岗。',
  '深蓝商务套装搭配工牌，桌面摆合同与印章','浅色衬衫搭配马甲','冷灰',
  '坐在办公桌前审阅合同，红笔在条款上批注','合同审阅',
  '立于公司logo墙前抱文件夹，姿态端正','文化墙立姿',
  '与业务部门开会做合规提示，白板写满要点','合规宣讲',
  '合同骑缝章与批注笔迹细节','会议室玻璃后独自梳理材料'),
 ('公证员','公证窗口与国徽场景，庄重权威的公证形象，适合公证员与公证助理。',
  '制服式深色西装搭配徽章与白衬衫','深色夹克式正装','浅灰',
  '在公证处窗口为文书加盖公证章，动作端正','窗口用印',
  '立于国徽与法条书架前双手交叠，庄重得体','国徽前立姿',
  '为当事人宣读公证书，一手持文书一手指向条款','宣读证书',
  '公证印章与文书钢印细节特写','接待室解释所需材料清单'),
 ('知识产权顾问','专利文书与事务所场景，专业理性的知产形象，适合专利代理与IP顾问。',
  '商务休闲西装搭配浅色衬衫，手持技术交底书','针织衫搭配衬衫','暖灰',
  '在专利文书墙前翻看授权证书','文书墙前',
  '立于事务所大厅单手抱文件，玻璃幕墙延伸','大厅立姿',
  '与发明人围桌讨论技术方案，手指向图纸','技术洽谈',
  '专利证书编号与图纸线条细节','投影前讲解权利要求书'),
]),
('科技互联网', [
 ('软件工程师','工位多屏与站会场景，干练务实的工程师形象，适合研发与技术岗求职。',
  '简约纯色衬衫搭配工牌，手持笔记本','格子衬衫搭配休闲外套','冷灰蓝',
  '坐在多屏代码工位前回身看向镜头，屏幕是整洁的代码','多屏工位',
  '立于开放办公区通道，单手抱笔记本，身后工位纵深','开放办公区',
  '与团队站在看板前开站会，手指贴在任务卡上','站会看板',
  '屏幕代码与机械键盘细节特写','咖啡角与同事讨论架构，手拿纸杯'),
 ('产品经理','需求看板与原型评审场景，思路清晰的推动者形象，适合产品与项目岗。',
  '商务休闲衬衫搭配卡其裤，手持马克笔','POLO衫搭配休闲西装','浅米白',
  '在需求看板前讲解产品原型，身后贴满便签','看板讲解',
  '立于会议室大屏流程图前单手叉腰','流程图前',
  '与设计师和开发围坐讨论方案，手比划交互路径','方案评审',
  '便签与原型线框图细节特写','白板前画用户旅程图，笔尖特写'),
 ('UI设计师','手绘板与作品墙场景，审美在线的设计师形象，适合UI、视觉与交互设计岗。',
  '设计感剪裁上衣搭配简约饰品，手持手绘笔','高领毛衣搭配西装外套','浅灰紫',
  '在手绘板前绘制界面，屏幕上是配色稿','手绘创作',
  '立于作品打印墙前抱臂，画面色彩映在身上','作品墙前',
  '与团队评审界面配色，手举色卡比对','配色评审',
  '色卡、笔尖与屏幕像素细节','工作室模型架旁翻看设计书'),
 ('数据分析师','数据大屏与双屏工位场景，冷静理性的分析形象，适合数据与BI岗。',
  '浅蓝衬衫搭配工牌，手持平板','深色高领毛衣','冷灰',
  '在数据可视化大屏前回身，屏上是折线与热力图','数据大屏',
  '立于办公区玻璃墙前抱笔记本，墙上是指标看板','玻璃墙前',
  '与团队围坐讨论图表结论，手指向增长曲线','图表研讨',
  '屏幕图表与指尖细节特写','双屏工位前比对报表'),
]),
('政务公职', [
 ('公务员','政务办公室与基层调研场景，端正稳重的公职形象，适合公务员与选调求职。',
  '深色夹克式正装搭配白衬衫，手持文件夹','简洁浅色衬衫','中性灰',
  '坐在政务办公桌后批阅文件，桌面文件整齐成摞','案头批阅',
  '立于政务大楼前抱文件夹，门廊立柱庄重','大楼前立姿',
  '在会议室听取汇报并记录，笔尖落在本上','会议记录',
  '文件抬头与钢笔细节特写','基层调研现场与群众站在田埂交谈'),
 ('事业单位职员','办公桌与档案室场景，踏实可靠的职员形象，适合事业编与文职岗。',
  '藏青商务套装搭配浅色衬衫','衬衫搭配针织背心','暖灰',
  '坐在办公桌前整理档案，电脑屏幕显示表格','档案整理',
  '立于单位文化墙前双手交叠','文化墙立姿',
  '与同事协作搬运整理材料盒，彼此递接','协作归档',
  '档案盒标签与目录细节特写','资料室书架前抽卷查阅'),
 ('社区工作者','服务站与入户走访场景，亲和热心的基层形象，适合社区岗与网格员。',
  '红色志愿者马甲搭配白衬衫与工牌','运动休闲套装','浅暖白',
  '在社区服务站前台为居民登记信息，桌面摆民情本','站点登记',
  '立于社区广场宣传栏前，身后是活动海报','广场宣传',
  '入户走访与老人坐在沙发上拉家常，手握记录本','入户走访',
  '民情记录本与便民手册细节','社区活动中心组织居民做手工'),
 ('窗口服务人员','政务窗口与导服台场景，规范亲切的服务形象，适合窗口与帮办代办岗。',
  '统一制服套装搭配工牌与白衬衫','制服外套敞开','浅蓝',
  '在政务服务窗口双手递出办理证件，微笑示意','窗口递件',
  '立于大厅导服台前单手轻引，背景是取号机与长队','导服引导',
  '为办事群众逐项指认材料，手指点在清单上','材料指引',
  '叫号屏与受理回执细节特写','大厅休息区讲解办事流程'),
]),
('商贸零售', [
 ('门店店长','货架与晨会场景，有执行力的门店管理者形象，适合店长与督导岗。',
  '修身黑色西装搭配门店胸牌','商务休闲衬衫搭配西裤','暖灰',
  '站在门店货架前抱臂，身后陈列整齐','货架陈列',
  '立于店门口迎宾位，单手轻推玻璃门','门口迎宾',
  '与店员围成半圈开晨会，手执任务板','晨会布置',
  '价签与陈列道具细节特写','仓库盘点现场手持扫码枪'),
 ('销售顾问','展厅与签约桌场景，热情专业的成交形象，适合销售顾问与大客户岗。',
  '深蓝西装搭配工牌与白衬衫','浅色衬衫袖口微卷','冷灰',
  '在展厅产品旁介绍功能，一手扶产品一手指向细节','产品讲解',
  '立于品牌logo墙前双手交叠','品牌墙立姿',
  '为客户演示产品细节，客户伸手触摸','演示体验',
  '产品质感与手卡特写','洽谈桌前递上签约笔'),
 ('电商运营','直播工位与选品货架场景，节奏敏捷的运营形象，适合电商与直播运营岗。',
  '休闲衬衫搭配工牌，手持选品样品','纯色T恤搭配外套','浅灰白',
  '坐在直播工位前对着补光灯与多屏数据，手持卡片','直播中控',
  '立于选品货架前抱样品，货架纵深排开','选品货架',
  '与团队讨论大促排期，白板上写满时间轴','大促排期',
  '屏幕订单流与后台数据细节','仓储拣货区手持扫码枪核对'),
 ('采购经理','样品间与供应商车间场景，稳健的供应链形象，适合采购与供应链岗。',
  '灰色商务套装搭配腕表','便西搭配针织衫','中性灰',
  '在样品间拿起物料对照检测单据','样品核对',
  '立于供应商车间通道，单手指向产线','车间走访',
  '与供应商围桌谈判比价，桌面摊开报价单','比价谈判',
  '物料样品与报价单细节特写','物流园区站在货柜前清点'),
]),
('传媒文创', [
 ('记者编辑','编辑室与采访现场场景，敏锐可靠的新闻形象，适合记者、编辑与新媒体岗。',
  '简洁衬衫搭配西装外套，手持采访本与录音笔','风衣搭配围巾','冷灰',
  '在新闻编辑室多屏前查看稿，屏幕是排版界面','编室看稿',
  '立于报社大厅抱采访本，身后是公告屏','大厅立姿',
  '在采访现场举话筒提问，受访者侧身作答','现场采访',
  '录音笔波形与采访本字迹细节','突发事件外景举相机拍摄'),
 ('主持人','演播室主播台与舞台场景，大方有镜头感的主持形象，适合主持与出镜岗。',
  '礼服式正装搭配手卡','休闲西装搭配白衬衫','深蓝',
  '坐在演播室主播台后目视镜头，台面是提词器与话筒','主播台前',
  '立于舞台灯光下手执手卡，背景大屏延展','舞台执卡',
  '与嘉宾在沙发上对谈，身体微微前倾','嘉宾对谈',
  '话筒与提词器文字细节','后台走廊边走边核对流程单'),
 ('平面设计师','作品打印墙与打样台场景，有审美主张的设计形象，适合平面与品牌设计师。',
  '设计感黑色上衣搭配银饰，手持色卡','高领毛衣搭配工装外套','浅灰',
  '在作品打印墙前比对打样稿，手举两张纸','打样比对',
  '立于工作室长桌旁抱臂，桌面铺满海报稿','工作室立姿',
  '与客户并坐比色，手指点在色块上','客户比色',
  '色卡与印刷网点细节特写','丝网印刷台拉起刮板'),
 ('摄影师','影棚灯架与外景取景场景，专业有品位的摄影形象，适合摄影师与修图师。',
  '工装衬衫搭配相机背带，手持单反','户外机能夹克','中性灰',
  '在影棚灯架前举起相机试光，柔光箱亮着','棚内试光',
  '立于外景地手拎镜头袋，远山作背景','外景踩点',
  '指导模特摆姿，一手比划方向','指导摆姿',
  '镜头刻度与测光表细节特写','山地取景俯身看构图'),
]),
('工业工程', [
 ('机械工程师','图纸桌与车间场景，扎实严谨的工科形象，适合机械与结构工程师。',
  '浅蓝衬衫搭配工牌，手持图纸','Polo衫搭配工装外套','冷灰',
  '在图纸桌前俯身审阅CAD图，桌面摊开图纸','图纸审阅',
  '立于车间设备旁抱臂，机床纵深在身后','车间设备旁',
  '与技师围在装配台讨论，手指向部件','装配讨论',
  '游标卡尺与图纸线条细节','数控机床前查看面板'),
 ('建筑工程师','工地围挡与在建楼层场景，稳重的现场形象，适合土建与施工管理岗。',
  '白衬衫搭配安全帽与反光背心','工装夹克搭配长裤','暖灰',
  '在工地围挡前展开蓝图细看，安全帽檐投下光','蓝图现场',
  '立于在建楼层远眺结构框架，风掀起衣角','楼层远眺',
  '与施工队围在模板旁做技术交底，手指节点','现场交底',
  '安全帽与钢筋节点细节','绑扎区核对验收单'),
 ('电气工程师','配电柜与控制室场景，精细可靠的技术形象，适合电气与自动化工程师。',
  '工装衬衫搭配绝缘手套与工牌','Polo衫搭配工装裤','冷灰蓝',
  '在配电柜前用万用表检测，柜内线路整齐','柜前检测',
  '立于变电站设备群前抱臂，构架延伸','设备群前',
  '与班组一起排查线路，一人举灯一人接线','班组排查',
  '万用表读数与端子排细节','控制室大屏前监盘'),
 ('项目经理','项目会议室与工地入口场景，全局在握的管理形象，适合工程项目经理。',
  '商务休闲西装搭配安全帽，手持图纸筒','衬衫搭配马甲','中性灰',
  '在项目会议室进度板前讲解节点，笔尖点在里程碑','进度讲解',
  '立于工地入口单手抱图纸筒，身后是施工大门','入口立姿',
  '主持监理例会，与各方围坐讨论','监理例会',
  '安全帽与进度表细节特写','塔吊背景前接听电话沟通'),
]),
('房地产建筑', [
 ('房产经纪人','门店房源墙与带看场景，干练可信的置业形象，适合房产经纪与置业顾问。',
  '深色西装搭配工牌与白衬衫，手持钥匙','商务休闲衬衫','暖灰',
  '在门店房源墙前介绍户型，手指向挂牌','房源介绍',
  '立于样板间门口侧身伸手引导','样板间引导',
  '带客户看房讲解户型，摊开平面图','带看讲解',
  '钥匙串与户型图细节特写','小区园林边与客户散步带看'),
 ('建筑设计师','模型桌与图纸墙场景，理性又有审美的设计形象，适合建筑与规划设计师。',
  '设计感黑色上衣，手持铅笔与模型件','高领毛衣搭配西装','浅灰',
  '在模型桌前摆放体块模型，周围是切割工具','模型推敲',
  '立于图纸墙前抱臂，整墙A1图纸','图纸墙前',
  '与团队围在模型旁评审方案，手指向立面','方案评审',
  '铅笔线条与白模材质细节','工作室大样图前比对'),
 ('室内设计师','材料样板墙与软装现场场景，有品位的生活美学形象，适合室内与软装设计师。',
  '质感针织衫搭配简约饰品，手持色卡','亚麻衬衫搭配长裤','暖白',
  '在材料样板墙前比对石材与布料，手举两块','样板比对',
  '立于软装样板间沙发旁单手扶靠背','样板间立姿',
  '与客户一起比对布料小样，并肩而坐','布料定样',
  '石材纹理与色卡细节','施工现场核对插座定位'),
 ('物业经理','服务中心与园区巡查场景，稳重贴心的物业形象，适合物业经理与客服主管。',
  '制服式深蓝西装搭配工牌与对讲机','便西搭配衬衫','中性灰',
  '在物业服务中心前台受理报修，桌面摆登记本','前台受理',
  '立于小区主入口岗亭旁，道闸与绿化延伸','入口立姿',
  '与业主在长椅旁沟通诉求，认真记录','业主沟通',
  '对讲机与工牌细节特写','园区绿化边巡查设备'),
]),
('餐饮酒店', [
 ('行政主厨','灶台与后厨场景，有气场的大厨形象，适合主厨、厨师长与餐饮创业。',
  '白色厨师服搭配高帽与领巾，手持汤勺','厨师服从简内搭便装','暖灰',
  '在灶台前舀汤试味，火焰与蒸汽腾起','灶台试味',
  '立于开放式厨房中央抱臂，身后出菜口灯火通明','明档立姿',
  '在后厨向团队布置出品，手指点向备料台','出品布置',
  '锅铲与刀工细节特写','食材市场挑选手掌沾着水珠'),
 ('甜品师','裱花台与展示柜场景，细腻甜美的烘焙形象，适合甜品师与烘焙师。',
  '浅杏烘焙服搭配围裙与打蛋器','浅色围裙搭配便装','浅粉白',
  '在裱花台前为蛋糕裱花，手腕稳定专注','裱花制作',
  '立于甜品展示柜前双手交叠，柜内灯光明亮','展示柜前',
  '带着孩子做裱花，手把手扶住裱花袋','亲子烘焙',
  '糖霜纹理与裱花嘴细节','烘焙工作室翻烤盘'),
 ('酒店前厅经理','前台与大堂礼宾场景，优雅周到的待客形象，适合前厅、礼宾与酒店管理。',
  '深色制服套装搭配领结丝巾与白手套','商务西装搭配衬衫','暖金灰',
  '在前台接待台后双手递上房卡，微笑标准','递卡迎客',
  '立于大堂礼宾位单手扶行李车，背景是挑高大堂','大堂礼宾',
  '为客人办理入住并指引电梯，手指向楼层牌','入住引导',
  '房卡与服务铃细节特写','行政酒廊整理吧台'),
 ('咖啡师','吧台与烘焙机场景，讲究风味的咖啡形象，适合咖啡师与烘焙师。',
  '牛仔围裙搭配白衬衫，手持拉花缸','纯色衬衫围裙','暖棕',
  '在吧台前做拉花，奶泡与浓缩交融','拉花瞬间',
  '立于意式咖啡机旁双手抱手，磨豆机与豆罐成排','机旁立姿',
  '为客人讲解单品豆风味，手举杯鼻闻','杯测讲解',
  '手冲壶水流与滤杯细节','烘焙机旁查看色卡'),
]),
('美妆时尚', [
 ('化妆造型师','化妆台与后台场景，精致有审美的造型形象，适合化妆师与造型师。',
  '黑色质感工装搭配工具腰带，手持刷具','全黑简约上衣','浅灰黑',
  '在化妆台前为模特上妆，刷尖轻扫眼影','台前上妆',
  '立于造型工作室抱化妆箱，身后是假发与饰品架','工作室立姿',
  '为模特调整妆面，一手扶脸一手执刷','妆面微调',
  '刷具毛峰与调色盘细节','后台举粉饼补妆'),
 ('服装搭配师','衣橱挂架与试衣间场景，会穿会搭的搭配形象，适合搭配师与形象顾问。',
  '层次感的时装搭配胸针与丝巾','简约廓形外套','浅米灰',
  '在衣橱挂架前挑选衣物，手举两件比对','衣橱选衣',
  '立于试衣间外抱样衣，帘幕与镜面延伸','试衣间外',
  '为客户搭配整套造型，为其整理肩线','整体造型',
  '面料纹理与吊牌细节','买手店翻Lookbook'),
 ('美甲美睫师','操作台与色板墙场景，精致耐心的美业形象，适合美甲美睫师与培训讲师。',
  '白色工作大褂搭配手套与工具盘','浅色制服套装','浅粉',
  '在操作台前为顾客修甲，台灯照亮指尖','修甲操作',
  '立于甲油色板墙前双手交叠，色板成排','色板墙前',
  '与客户沟通款式，手举色卡比对','款式沟通',
  '甲油刷与雕花工具细节','工作室沙发整理工具'),
 ('时尚买手','订货会样衣架与秀场场景，眼光独到的买手形象，适合买手与时尚编辑。',
  '干练廓形西装搭配墨镜与样册','街头感时装外套','冷灰',
  '在订货会样衣架前翻看样衣，手执订单册','订货看样',
  '立于秀场后排手持节目册，T台灯光在前','秀场观礼',
  '与品牌方洽谈选款，手指向挂样','选款洽谈',
  '订单册与面料小样细节','showroom里比对色卡'),
]),
]

# 6 个风格槽位：影棚标准 / 工作场景 / 全身环境 / 互动瞬间 / 近景特写 / 休闲商务
SHOTS = [
    ('影棚标准半身',
     '{cloth}，正面微侧15度双肩平衡，神情自信从容，{bg}纯色渐变影棚背景；胸部以上标准商务头像构图'),
    ('{w_short}',
     '{cloth}，{work}；半身偏侧构图，环境元素清晰可辨但不抢主体'),
    ('全身环境照',
     '{cloth}，{full}；膝上全身构图，人物占画面三分之二，环境纵深拉开'),
    ('{i_short}',
     '{cloth}，{inter}；抓拍式自然瞬间，视线不直视镜头'),
    ('近景特写',
     '{cloth}，肩部以上近景，眼神专注有神，{close}；面部为绝对主体，皮肤质感细腻'),
    ('休闲商务照',
     '{cloth2}，{casual}；轻松微笑，生活化自然光'),
]

def q(s):
    assert "'" not in s and '\\' not in s, '不允许半角引号/反斜杠: ' + s[:40]
    return s.replace('\n', '')

def prompt(ind, prof, shot_idx, d):
    lead = ('将这张人像照片转换为' + ind + '行业「' + prof + '」的职业形象照：'
            '严格保持照片中人物的面部特征、脸型、五官、发型与性别完全一致，与原图为同一人，'
            '仅更换服装、配饰、姿态与场景。一位气质干练的东方职场人士（性别与原图一致），')
    body = SHOTS[shot_idx][1].format(
        cloth=d['cloth'], cloth2=d['cloth2'], bg=d['bg'], work=d['work'],
        full=d['full'], inter=d['inter'], close=d['close'], casual=d['casual'],
        w_short=d['w_short'], i_short=d['i_short'])
    tail = ('；专业商务人像摄影，柔和三点布光，肤色自然通透，发丝与面料质感清晰，'
            '浅景深背景虚化，画面干净高级，竖版构图，高清画质，8K，AIGC生成。')
    return q(lead + body + tail)

FIELDS = ['prof', 'desc', 'cloth', 'cloth2', 'bg', 'work', 'w_short', 'full', 'f_short', 'inter', 'i_short', 'close', 'casual']

out = []
out.append('-- ------------------------------------------------------------------')
out.append('-- 形象照主题模板预置（按行业×职业，幂等，可重复执行）')
out.append('-- 结构：一级「Ai照相馆」(aid=1,pid=0,id=1) → 二级「形象照」→ 三级=12 行业 → 主题=48 职业 → 风格模板=288')
out.append('-- 判存：分类 aid+pid+name；主题 aid+bid+name+description；模板 aid+name；关联走 UNIQUE 索引 INSERT IGNORE')
out.append('-- 状态：主题与模板均 status=0 下架（封面空，待运营上传样片后批量上架）；多选按主题价 29.90 含 3 个，超额 9.90')
out.append('--       分类同样 status=0 下架，避免 C 端出现点开为空的分类；运营上架主题前先把下面 13 个分类改为 status=1')
out.append('-- 工作流：沿用写真同款保脸图生流；提示词不硬编码性别，男女共用同一风格模板')
out.append('-- ------------------------------------------------------------------')
out.append('')
out.append('-- 1) 新建二级分类「形象照」')
out.append('INSERT INTO ddwx_photo_category (aid,pid,name,source,sort,status,createtime,updatetime)')
out.append("SELECT 1,1,'形象照','manual',65,0,UNIX_TIMESTAMP(),UNIX_TIMESTAMP() FROM DUAL")
out.append("WHERE NOT EXISTS (SELECT 1 FROM ddwx_photo_category c WHERE c.aid=1 AND c.pid=1 AND c.name='形象照');")
out.append('')

out.append('-- 2) 新建 12 个三级分类（行业，sort 递减对齐清单顺序）')
out.append('DROP TEMPORARY TABLE IF EXISTS tmp_pz_ind;')
out.append('CREATE TEMPORARY TABLE tmp_pz_ind (name VARCHAR(50) NOT NULL, sort INT NOT NULL) DEFAULT CHARSET=utf8mb4;')
vals = []
for i, (ind, _) in enumerate(INDUSTRIES):
    q(ind)
    vals.append("('%s',%d)" % (ind, (12 - i) * 10))
out.append('INSERT INTO tmp_pz_ind (name, sort) VALUES\n' + ',\n'.join(vals) + ';')
out.append('INSERT INTO ddwx_photo_category (aid,pid,name,source,sort,status,createtime,updatetime)')
out.append("SELECT 1,p.id,t.name,'manual',t.sort,0,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()")
out.append('FROM tmp_pz_ind t')
out.append("JOIN ddwx_photo_category p ON p.aid=1 AND p.pid=1 AND p.name='形象照'")
out.append('WHERE NOT EXISTS (SELECT 1 FROM ddwx_photo_category c WHERE c.aid=1 AND c.pid=p.id AND c.name=t.name);')
out.append('')

themes, tpls = [], []
for ind, plist in INDUSTRIES:
    for raw in plist:
        assert len(raw) == len(FIELDS), '字段数不匹配: ' + raw[0] + ' -> ' + str(len(raw))
        d = dict(zip(FIELDS, raw))
        for v in d.values():
            q(v)
        theme_name = d['prof'] + '形象照'
        assert theme_name not in [t[1] for t in themes], '主题重名: ' + theme_name
        themes.append((ind, theme_name, d['desc']))
        for si, shot in enumerate(SHOTS):
            shot_name = shot[0].format(w_short=d['w_short'], i_short=d['i_short'])
            if si == 2:
                shot_name = d['f_short']
            tpls.append((theme_name, ind, d['prof'] + '·' + shot_name, prompt(ind, d['prof'], si, d)))
assert len(themes) == 48 and len(tpls) == 288, '数量不符: %d/%d' % (len(themes), len(tpls))
assert len(set(t[2] for t in tpls)) == 288, '模板名重'

out.append('-- 3) 新建 48 个职业主题（多选按主题价，全部下架）')
out.append('DROP TEMPORARY TABLE IF EXISTS tmp_pz_theme;')
out.append('CREATE TEMPORARY TABLE tmp_pz_theme (ind VARCHAR(50) NOT NULL, name VARCHAR(100) NOT NULL, descr VARCHAR(255) NOT NULL, sort INT NOT NULL) DEFAULT CHARSET=utf8mb4;')
vals = []
for i, (ind, name, desc) in enumerate(themes):
    vals.append("('%s','%s','%s',%d)" % (ind, name, desc, 48 - i))
out.append('INSERT INTO tmp_pz_theme (ind, name, descr, sort) VALUES\n' + ',\n'.join(vals) + ';')
out.append('INSERT INTO ddwx_photo_theme (aid,bid,name,description,cover,base_price,included_count,extra_price,select_mode,sales,sort,status,tag_id,createtime,updatetime)')
out.append("SELECT 1,0,t.name,t.descr,'',%s,%d,%s,0,0,t.sort,0,0,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()" % (BASE_PRICE, INCLUDED, EXTRA))
out.append('FROM tmp_pz_theme t')
out.append('WHERE NOT EXISTS (SELECT 1 FROM ddwx_photo_theme pt WHERE pt.aid=1 AND pt.bid=0 AND pt.name=t.name AND pt.description=t.descr);')
out.append('')
out.append('-- 4) 主题双挂关联：三级（行业）+ 二级（形象照，保证 C 端两级筛选可见）')
out.append('INSERT IGNORE INTO ddwx_photo_theme_category (aid,theme_id,category_id,createtime)')
out.append('SELECT 1,pt.id,c3.id,UNIX_TIMESTAMP()')
out.append('FROM ddwx_photo_theme pt')
out.append('JOIN tmp_pz_theme t ON t.name=pt.name AND t.descr=pt.description')
out.append("JOIN ddwx_photo_category c2 ON c2.aid=1 AND c2.pid=1 AND c2.name='形象照'")
out.append('JOIN ddwx_photo_category c3 ON c3.aid=1 AND c3.pid=c2.id AND c3.name=t.ind')
out.append('WHERE pt.aid=1 AND pt.bid=0;')
out.append('')
out.append('INSERT IGNORE INTO ddwx_photo_theme_category (aid,theme_id,category_id,createtime)')
out.append('SELECT 1,pt.id,c2.id,UNIX_TIMESTAMP()')
out.append('FROM ddwx_photo_theme pt')
out.append('JOIN tmp_pz_theme t ON t.name=pt.name AND t.descr=pt.description')
out.append("JOIN ddwx_photo_category c2 ON c2.aid=1 AND c2.pid=1 AND c2.name='形象照'")
out.append('WHERE pt.aid=1 AND pt.bid=0;')
out.append('')

out.append('-- 5) 新建 288 个风格模板（每职业 6 构图：影棚标准/工作场景/全身环境/互动瞬间/近景特写/休闲商务）')
out.append('DROP TEMPORARY TABLE IF EXISTS tmp_pz_tpl;')
out.append('CREATE TEMPORARY TABLE tmp_pz_tpl (theme VARCHAR(100) NOT NULL, ind VARCHAR(50) NOT NULL, name VARCHAR(100) NOT NULL, prompt VARCHAR(2000) NOT NULL) DEFAULT CHARSET=utf8mb4;')
chunk = []
for theme_name, ind, tname, pp in tpls:
    js = json.dumps({'prompt': pp}, ensure_ascii=False, separators=(',', ':'))
    assert "'" not in js and len(js) < 2000, '过长或含引号: ' + tname
    chunk.append("('%s','%s','%s','%s')" % (theme_name, ind, tname, js))
out.append('INSERT INTO tmp_pz_tpl (theme, ind, name, prompt) VALUES\n' + ',\n'.join(chunk) + ';')
out.append('INSERT INTO ddwx_photo_template (aid,bid,name,category,cate_id,tag_id,media_type,workflow_id,params_map,cover,price,sort,status,point_price,photo_count,charge_mode,createtime,updatetime)')
out.append("SELECT 1,0,t.name,'guofeng',c3.id,0,'photo','%s',t.prompt,'',%s,0,0,0,1,'money',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()" % (WF, TPL_PRICE))
out.append('FROM tmp_pz_tpl t')
out.append("JOIN ddwx_photo_category c2 ON c2.aid=1 AND c2.pid=1 AND c2.name='形象照'")
out.append('JOIN ddwx_photo_category c3 ON c3.aid=1 AND c3.pid=c2.id AND c3.name=t.ind')
out.append('WHERE NOT EXISTS (SELECT 1 FROM ddwx_photo_template pt WHERE pt.aid=1 AND pt.name=t.name);')
out.append('')

out.append('-- 6) 模板分类关联表补挂（三级 + 二级）')
out.append('INSERT IGNORE INTO ddwx_photo_template_category (aid,template_id,category_id,createtime)')
out.append('SELECT 1,pt.id,pt.cate_id,UNIX_TIMESTAMP()')
out.append('FROM ddwx_photo_template pt')
out.append('JOIN tmp_pz_tpl t ON t.name=pt.name')
out.append('WHERE pt.aid=1;')
out.append('')
out.append('INSERT IGNORE INTO ddwx_photo_template_category (aid,template_id,category_id,createtime)')
out.append('SELECT 1,pt.id,c2.id,UNIX_TIMESTAMP()')
out.append('FROM ddwx_photo_template pt')
out.append('JOIN tmp_pz_tpl t ON t.name=pt.name')
out.append("JOIN ddwx_photo_category c2 ON c2.aid=1 AND c2.pid=1 AND c2.name='形象照'")
out.append('WHERE pt.aid=1;')
out.append('')

out.append('-- 7) 主题↔风格模板关联（每主题 6 条）')
out.append('INSERT IGNORE INTO ddwx_photo_theme_template (aid,theme_id,template_id,createtime)')
out.append('SELECT 1,th.id,tp.id,UNIX_TIMESTAMP()')
out.append('FROM tmp_pz_tpl t')
out.append('JOIN ddwx_photo_theme th ON th.aid=1 AND th.bid=0 AND th.name=t.theme')
out.append('JOIN ddwx_photo_template tp ON tp.aid=1 AND tp.name=t.name;')
out.append('')
out.append('DROP TEMPORARY TABLE IF EXISTS tmp_pz_tpl;')
out.append('DROP TEMPORARY TABLE IF EXISTS tmp_pz_theme;')
out.append('DROP TEMPORARY TABLE IF EXISTS tmp_pz_ind;')
out.append('')
out.append('-- ------------------------------------------------------------------')
out.append('-- 运营上线（补完模板 cover 后按需执行）')
out.append('-- UPDATE ddwx_photo_category SET status=1,updatetime=UNIX_TIMESTAMP() WHERE aid=1 AND (id=266 OR pid=266);')
out.append("-- UPDATE ddwx_photo_theme SET status=1,updatetime=UNIX_TIMESTAMP() WHERE aid=1 AND name LIKE '%形象照';")
out.append('-- UPDATE ddwx_photo_template SET status=1,updatetime=UNIX_TIMESTAMP() WHERE aid=1 AND cate_id BETWEEN 267 AND 278;')
out.append('-- 回滚（仅删本批预置，不动存量模板与订单）')
out.append("-- DELETE rel FROM ddwx_photo_theme_template rel JOIN ddwx_photo_theme th ON th.id=rel.theme_id WHERE th.aid=1 AND th.name LIKE '%形象照';")
out.append('-- DELETE FROM ddwx_photo_theme_category WHERE aid=1 AND (category_id=266 OR category_id IN (SELECT id FROM ddwx_photo_category WHERE pid=266));')
out.append('-- DELETE FROM ddwx_photo_template_category WHERE aid=1 AND (category_id=266 OR category_id IN (SELECT id FROM ddwx_photo_category WHERE pid=266));')
out.append('-- DELETE FROM ddwx_photo_template WHERE aid=1 AND cate_id BETWEEN 267 AND 278;')
out.append("-- DELETE FROM ddwx_photo_theme WHERE aid=1 AND name LIKE '%形象照';")
out.append('-- DELETE FROM ddwx_photo_category WHERE aid=1 AND (id=266 OR pid=266);')

path = '/home/www/ai.eivie.cn/install/photo_portrait_theme_preset.sql'
with open(path, 'w', encoding='utf-8') as f:
    f.write('\n'.join(out) + '\n')
print('行业 %d / 主题 %d / 风格模板 %d -> %s' % (len(INDUSTRIES), len(themes), len(tpls), path))

