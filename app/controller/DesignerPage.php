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
// | 页面设计
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\Log;
use think\facade\View;
use think\facade\Db;

class DesignerPage extends Common
{
    public $type = 0;//类型 0 常规设计页面 1模板库 2:子账号模板库（模板库类型同样是1）
    public $into = 0;//进入方式 0：默认普通 1：控制台
    public $template_auth = 0;//模板权限 0：无模板权限 1：主账号权限 2:子账号权限
    public function initialize(){
        parent::initialize();
        $type = input('?param.type')?input('param.type/d'):0;
        $into = input('?param.into')?input('param.into/d'):0;
        $this->type = $type;
        $this->into = $into;
    }
	//列表
	public function index(){
		$page = input('param.page');
		$limit = input('param.limit');
		if(input('param.field') && input('param.order')){
					$orderField = input('param.field/s', '');
		$orderDir   = strtolower(input('param.order/s', 'desc'));
		if($orderField !== '' && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $orderField) && in_array($orderDir, ['asc','desc'])){
			$order = $orderField.' '.$orderDir;
		}else{
			$order = Db::raw('if(ishome=0,999,ishome),id');
		}
		}else{
			$order = Db::raw('if(ishome=0,999,ishome),id');
		}
        $type = $this->type;//0 常规设计页面 1模板库 2:子账号模板库（模板库类型同样是1）
        $into = $this->into;
        if(bid>0){
            //还原商家设置的个人中心页面
            Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('ishome',2)->update(['ishome'=>0]);
        }
		$where = array();
        $where[] = ['template_id','=',0];
        if(!$type){
            $where[] = ['aid','=',aid];
            $where[] = ['bid','=',bid];
        }else{
            $aid = 1;$bid=0;
            //重置aid 和 bid
            $where[] = ['aid','=',$aid];
            $where[] = ['bid','=',$bid];
        }
        if(false){}else{
            if($cid){
                $where[] = ['cid','=',$cid];
            }
        }
		if(input('param.name')) $where[] = ['name','like','%'.input('param.name').'%'];
        if(input('?param.ishome')) $where[] = ['ishome','=',input('param.ishome')];
        if(request()->isAjax()){
			$count = 0 + Db::name('designerpage')->where($where)->count();
			$data = Db::name('designerpage')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		$count = 0 + Db::name('designerpage')->where($where)->count();
		$datalist = Db::name('designerpage')->where($where)->limit(10)->order($order)->select()->toArray();
		View::assign('count',$count);
		View::assign('datalist',$datalist);
        if($this->auth_data == 'all' || in_array('DesignerPage/*',$this->auth_data) || in_array('DesignerPage/sethome',$this->auth_data)){
            $auth['setHome'] = true;
        }else{
            $auth['setHome'] = false;
        }
        if($this->auth_data == 'all' || in_array('DesignerPage/*',$this->auth_data) || in_array('DesignerPage/rehome',$this->auth_data)){
            $auth['rehome'] = true;
        }else{
            $auth['rehome'] = false;
        }
        if($this->auth_data == 'all' || in_array('DesignerPage/*',$this->auth_data) || in_array('DesignerPage/del',$this->auth_data)){
            $auth['del'] = true;
        }else{
            $auth['del'] = false;
        }

        $auth['edit'] = $auth['copy'] = $auth['add']  = true;

        $auth['addmaterial'] = false;
        $typeparam = '';
        View::assign('typeparam',$typeparam);

        View::assign('auth',$auth);
        View::assign('type',$type);
        View::assign('into',$into);
        View::assign('template_auth',$this->template_auth);
		return View::fetch();
	}
	//编辑new
    public function editnew(){
        $type = $this->type;
        $into = $this->into;
        $province = input('province');
        $city = input('city');
        if(request()->isAjax()){
            $id = input('post.id/d');
            $content = input('post.content');
            $pageinfo = input('post.pageinfo');
            $expectedUpdatetime = input('post.updatetime/d', 0);
            if($id){
                $designerpage = Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
                if($designerpage && $expectedUpdatetime > 0 && intval($designerpage['updatetime']) !== $expectedUpdatetime){
                    return json(['status' => 0, 'msg' => '页面已被其他管理员更新，请刷新后重新编辑']);
                }
                }
            $info = array();
            try {
                $info['content'] = \app\common\Common::geteditorcontent($content,aid,bid);
            } catch (\Exception $e) {
                return json(['status' => 0, 'msg' => $e->getMessage()]);  
            }
                 
          
            $info['pageinfo'] = $pageinfo;
            $pageinfo = json_decode($pageinfo,true);
            $info['name'] = $pageinfo[0]['params']['title'];
            if(!$designerpage){
                $info['createtime'] = time();
                $info['aid'] = aid;
                $info['bid'] = bid;
            }
            $info['updatetime'] = time();

            if($designerpage){
                $query = Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('id',$designerpage['id']);
                if($expectedUpdatetime > 0) $query->where('updatetime', $expectedUpdatetime);
                $updated = $query->update($info);
                if(!$updated){
                    $current = Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('id',$designerpage['id'])->find();
                    $sameContent = $current && $current['content'] === $info['content'] && $current['pageinfo'] === $info['pageinfo'];
                    if(!$sameContent) return json(['status' => 0, 'msg' => '页面已被其他管理员更新，请刷新后重新编辑']);
                }
                $pageid = $designerpage['id'];
                \app\common\System::plog('编辑自定义页面'.$pageid);
            }else{
                $pageid = Db::name('designerpage')->insertGetId($info);
                \app\common\System::plog('添加自定义页面');
            }
            return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index'),'pageid'=>$pageid]);
        }
        $id = input('param.id/d');
        if($id){
            $info = Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
        }else{
            $info = array('id'=>'');
        }

        $uid = 0;
        $pagedata = $info['content'] && json_decode($info['content']) ? $info['content'] : '[]';
        $pagedata = \app\common\System::initpagecontent($pagedata,aid,-1,'all','','','',0,0,$uid);
        $pageinfo = $info['pageinfo'] && json_decode($info['pageinfo']) ? $info['pageinfo'] : '[{"id":"M0000000000000","temp":"topbar","params":{"title":"默认标题","gid":0,"bgmode":0,"bgcolor":"#F5F5F5","bgtopcolor":"#F5F5F5","bgbottomcolor":"#F5F5F5","needlogin":"0","quanxian":{"all":true},"fufei":"0","showgg":0,"ggcover":0,"ggskip":1,"guanggao":"'.PRE_URL.'/static/imgsrc/picture-1.jpg","hrefurl":"","ggrenqun":{"0":true},"cishu":"0","NavColorType":"0","NavFontColor":"0","NavBgColor":"'.t('color1').'"}}]';
        $dc = getcustom('restaurant') ? 1 : 0;
        View::assign('dc',$dc);
        $mendianlist = [];
        if(in_array($this->user['isadmin'],[1,2])){
            View::assign('isadmin',true);
        }

        $cat_type = 0;
        if(false){}else{
            }
        $areaBids = [];
        $mendian_upgrade = false;
		$platform = Db::name('admin')->where('id',aid)->value('platform');
	
		$sysset = getAdminSet(aid, 'nav_bgcolortype,nav_bgcolor');
        $nav_bgcolor = t('color1');
        if($sysset['nav_bgcolortype'] == 1 && $sysset['nav_bgcolor']){
            $nav_bgcolor = $sysset['nav_bgcolor'];
        }
        View::assign('platform',explode(',',$platform));
		View::assign('mendian_upgrade',$mendian_upgrade);
        View::assign('areaBids',$areaBids);
        View::assign('cat_type',$cat_type);
        View::assign('type',$type);
        View::assign('into',$into);
        View::assign('info',$info);
        View::assign('pagedata',$pagedata);
        View::assign('pageinfo',$pageinfo);
        $typeparam = '';
        View::assign('typeparam',$typeparam);
        View::assign('nav_bgcolor',$nav_bgcolor);
        //AI照片模板列表（页面设计-AI组件-AI模板）
        $tpllist = Db::name('photo_template')->Field('id,name,category,media_type,price,point_price,charge_mode,cover')->where('aid',aid)->where('status',1)->order('sort desc,id asc')->select()->toArray();
        foreach($tpllist as $tk=>$tv){
            $tpllist[$tk]['price'] = floatval($tv['price']);
            $tpllist[$tk]['point_price'] = intval($tv['point_price']);
            if($tv['cover']) $tpllist[$tk]['cover'] = PRE_URL.'/'.ltrim($tv['cover'],'/');
        }
        View::assign('tpllist',$tpllist);
        //AI主题模板列表（页面设计-AI组件-主题模板手动选择用）
        $themelist = Db::name('photo_theme')->Field('id,name,description,cover,base_price,included_count,extra_price,status')->where('aid',aid)->where('bid',bid)->where('status',1)->order('sort desc,id asc')->select()->toArray();
        $themelist = $this->fillThemeCovers($themelist);
        foreach($themelist as $tk=>$tv){
            $themelist[$tk]['base_price'] = floatval($tv['base_price']);
            $themelist[$tk]['extra_price'] = floatval($tv['extra_price']);
            $themelist[$tk]['included_count'] = intval($tv['included_count']);
            $themelist[$tk]['price'] = $themelist[$tk]['base_price'];
            $themelist[$tk]['pricetxt'] = '基础价 ¥'.number_format($themelist[$tk]['base_price'],2).' 含'.$themelist[$tk]['included_count'].'个';
            $themelist[$tk]['media_type'] = 'photo';
            $themelist[$tk]['category'] = 'theme';
            if($tv['cover']) $themelist[$tk]['cover'] = PRE_URL.'/'.ltrim($tv['cover'],'/');
        }
        View::assign('themelist',$themelist);
        $this->assignAitplPanelData();
        return View::fetch();
    }
    /** AI模板组件自动跟随面板数据：照片模板分类树/商家/模板分组（editnew 与 designer_tab 两套编辑器共用）。 */
    private function assignAitplPanelData()
    {
        //照片模板分类（启用状态，最多三级，结构与商城商品分类面板一致）
        $aitplcatelist = Db::name('photo_category')->Field('id,name')->where('aid',aid)->where('status',1)->where('pid',0)->order('sort desc,id')->select()->toArray();
        foreach($aitplcatelist as $k=>$v){
            $child = Db::name('photo_category')->Field('id,name')->where('aid',aid)->where('status',1)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
            foreach($child as $k2=>$v2){
                $child2 = Db::name('photo_category')->Field('id,name')->where('aid',aid)->where('status',1)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
                $child[$k2]['child'] = $child2;
            }
            $aitplcatelist[$k]['child'] = $child;
        }
        View::assign('aitplcatelist',$aitplcatelist);
        //商家列表（所属商家筛选用，面板仅平台管理员显示）
        $aitplbnlist = Db::name('business')->Field('id,name')->where('aid',aid)->where('status',1)->order('sort desc,id desc')->select()->toArray();
        View::assign('aitplbnlist',$aitplbnlist);
        //模板分组（取自主题模板编辑页的商品分组）
        $aitplglist = Db::name('shop_group')->Field('id,name')->where('aid',aid)->order('sort desc,id')->select()->toArray();
        View::assign('aitplglist',$aitplglist);
    }
    /** AI模板组件：取分类及其全部启用子分类ID（photo_category 栈式展开，与前台渲染器同口径）。 */
    private function getAitplCateIds($cateId)
    {
        $cateId = intval($cateId);
        $ids = [];
        if($cateId > 0){
            $ids[] = $cateId;
            $pidMap = Db::name('photo_category')->where('aid',aid)->where('status',1)->column('pid','id');
            $stack = [$cateId];
            while($stack){
                $pid = array_pop($stack);
                foreach($pidMap as $cid=>$cpid){
                    if($cpid == $pid && !in_array($cid,$ids)){
                        $ids[] = $cid;
                        $stack[] = $cid;
                    }
                }
            }
        }
        return $ids;
    }
    /** 装修编辑器的主题预览同样使用当前可选模板的第一张封面。 */
    private function fillThemeCovers($themes)
    {
        $ids = array_map('intval', array_column($themes, 'id'));
        $covers = [];
        if ($ids) {
            $rows = Db::name('photo_template')->alias('t')
                ->join('photo_theme_template rel', 'rel.template_id=t.id')
                ->join('photo_theme th', 'th.id=rel.theme_id')
                ->where('rel.aid', aid)->where('rel.theme_id', 'in', $ids)
                ->where('th.aid', aid)->where('t.aid', aid)->whereRaw('t.bid=th.bid')
                ->where('t.status', 1)->where('t.media_type', 'photo')->where('t.photo_count', 1)
                ->where('t.cover', '<>', '')->field('rel.theme_id,t.cover')
                ->order('t.sort desc,t.id asc')->select()->toArray();
            foreach ($rows as $row) if (!isset($covers[$row['theme_id']])) $covers[$row['theme_id']] = $row['cover'];
        }
        foreach ($themes as &$theme) $theme['cover'] = isset($covers[$theme['id']]) ? $covers[$theme['id']] : '';
        unset($theme);
        return $themes;
    }

    private function prepareSplashAd(&$pageInfo)
    {
        $pageInfo = json_decode($pageInfo, true);
        foreach ($pageInfo as &$item) {
            if ($item['temp'] != 'topbar') {
                continue;
            }
            // 如果不存在广告字段
            if (!isset($item['params']['gglist'])) {
                $item['params']['gglist'] = [];
                $guanggao = explode(',', $item['params']['guanggao']);
                foreach ($guanggao as $gg) {
                    $item['params']['gglist'][] = [
                        'image' => $gg,
                        'url' => $item['params']['hrefurl'] ?? ''
                    ];
                }
            }
        }
        $pageInfo = json_encode($pageInfo, JSON_UNESCAPED_UNICODE);
    }
	//编辑
    public function edit(){
        $type = $this->type;//0常规设计页面 1模板库
        $into = $this->into;
        if(request()->isAjax()){
            $id = input('post.id/d');
            $content = input('post.content');
            $pageinfo = input('post.pageinfo');
            if($id){
                $designerpage = Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('id',$id)->find();
                }
            $info = array();
            try {
                $info['content'] = \app\common\Common::geteditorcontent($content,aid);
            } catch (\Exception $e) {
                return json(['status' => 0, 'msg' => $e->getMessage()]);  
            }
            $info['pageinfo'] = $pageinfo;
            $pageinfo = json_decode($pageinfo,true);
            $info['name'] = $pageinfo[0]['params']['title'];
            if(!$designerpage){
                $info['createtime'] = time();
                $info['aid'] = aid;
                $info['bid'] = bid;
            }
            $info['updatetime'] = time();

            if($designerpage){
                Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('id',$designerpage['id'])->update($info);
                $pageid = $designerpage['id'];
                \app\common\System::plog('编辑自定义页面'.$pageid);
            }else{
                $pageid = Db::name('designerpage')->insertGetId($info);
                \app\common\System::plog('添加自定义页面');
            }
            return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index'),'pageid'=>$pageid]);
        }
        if(input('param.id')){
            $info = Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('id',input('param.id/d'))->find();
        }else{
            $info = array('id'=>'');
        }
        $pagedata= $info['content'] && json_decode($info['content']) ? $info['content'] : '[]';
        $pagedata = \app\common\System::initpagecontent($pagedata,aid,-1);
		$pageinfo= $info['pageinfo'] && json_decode($info['pageinfo']) ? $info['pageinfo'] : "[{id:'M0000000000000',temp:'topbar',params:{title:'默认标题',gid:0,'bgcolor':'#f5f5f5','needlogin':'0',quanxian:{'all':true},fufei:'0',showgg:0,guanggao:'".PRE_URL.'/static/imgsrc/picture-1.jpg'."',hrefurl:'',ggrenqun:{'0':true},cishu:'0'}}]";
        $dc = getcustom('restaurant') ? 1 : 0;
        View::assign('dc',$dc);
        $mendianlist = [];
        if(in_array($this->user['isadmin'],[1,2])){
            View::assign('isadmin',true);
        }

        $cat_type = 0;
        if(false){}else{
            }

        View::assign('cat_type',$cat_type);
        View::assign('type',$type);
        View::assign('into',$into);
        View::assign('info',$info);
        View::assign('pagedata',$pagedata);
        View::assign('pageinfo',$pageinfo);

        $typeparam = '';
        View::assign('typeparam',$typeparam);
        return View::fetch();
    }
	//编辑选项卡内容
	public function designer_tab(){
        $article_id = input('param.article_id');
		$pagetitle = input('param.tabname');
		$tabid = input('param.tabid');
		$tabindexid = input('param.tabindexid');

        $where = [];
        $where[] = ['aid','=',aid];
        if($article_id) $where[] = ['article_id','=',$article_id];
        $where[] = ['tabid','=',$tabid];
        $where[] = ['tabindexid','=',$tabindexid];

		$info = Db::name('designerpage_tab')->where($where)->find();
		$pagedata= $info['content'] && json_decode($info['content']) ? $info['content'] : '[]';
		View::assign('pagetitle',$pagetitle);
		View::assign('pagedata',$pagedata);
		//AI照片模板列表（选项卡编辑器-AI模板组件手动选择用）
		$tpllist = Db::name('photo_template')->Field('id,name,category,media_type,price,point_price,charge_mode,cover')->where('aid',aid)->where('status',1)->order('sort desc,id asc')->select()->toArray();
		foreach($tpllist as $tk=>$tv){
		    $tpllist[$tk]['price'] = floatval($tv['price']);
		    $tpllist[$tk]['point_price'] = intval($tv['point_price']);
		    if($tv['cover']) $tpllist[$tk]['cover'] = PRE_URL.'/'.ltrim($tv['cover'],'/');
		}
		View::assign('tpllist',$tpllist);
		//AI主题模板列表（选项卡编辑器-AI组件-主题模板手动选择用）
		$themelist = Db::name('photo_theme')->Field('id,name,description,cover,base_price,included_count,extra_price,status')->where('aid',aid)->where('bid',bid)->where('status',1)->order('sort desc,id asc')->select()->toArray();
		$themelist = $this->fillThemeCovers($themelist);
		foreach($themelist as $tk=>$tv){
		    $themelist[$tk]['base_price'] = floatval($tv['base_price']);
		    $themelist[$tk]['extra_price'] = floatval($tv['extra_price']);
		    $themelist[$tk]['included_count'] = intval($tv['included_count']);
		    $themelist[$tk]['price'] = $themelist[$tk]['base_price'];
		    $themelist[$tk]['pricetxt'] = '基础价 ¥'.number_format($themelist[$tk]['base_price'],2).' 含'.$themelist[$tk]['included_count'].'个';
		    $themelist[$tk]['media_type'] = 'photo';
		    $themelist[$tk]['category'] = 'theme';
		    if($tv['cover']) $themelist[$tk]['cover'] = PRE_URL.'/'.ltrim($tv['cover'],'/');
		}
		View::assign('themelist',$themelist);
		$this->assignAitplPanelData();
		
		return View::fetch();
	}
	public function designer_tab_save(){
        $article_id = input('param.article_id');
		$tabid = input('post.tabid');
		$tabindexid = input('post.tabindexid');
		$content = input('post.tabpagedata');

        $where = [];
        $where[] = ['aid','=',aid];
        if($article_id) $where[] = ['article_id','=',$article_id];
        $where[] = ['tabid','=',$tabid];
        $where[] = ['tabindexid','=',$tabindexid];

		$designerpage = Db::name('designerpage_tab')->where($where)->find();

		$info = array();
        try {
            $info['content'] = \app\common\Common::geteditorcontent($content);
        } catch (\Exception $e) {
            return json(['status' => 0, 'msg' => $e->getMessage()]);  
        }
		if(!$designerpage){
			$info['createtime'] = time();
			$info['aid'] = aid;
            if($article_id) $info['article_id'] = $article_id;
			$info['tabid'] = $tabid;
			$info['tabindexid'] = $tabindexid;
		}
		$info['updatetime'] = time();
		if($designerpage){
            $where = [];
            $where[] = ['aid','=',aid];
            if($article_id) $where[] = ['article_id','=',$article_id];
            $where[] = ['tabid','=',$tabid];
            $where[] = ['tabindexid','=',$tabindexid];
			Db::name('designerpage_tab')->where($where)->update($info);
			$pageid = $designerpage['id'];
            \app\common\System::plog('编辑选项卡内容'.$pageid);
        }else{
			$pageid = Db::name('designerpage_tab')->insertGetId($info);
            \app\common\System::plog('添加选项卡内容'.$pageid);
		}
		return json(['status'=>1,'msg'=>'操作成功','pageid'=>$pageid]);
	}

	//设置成主页
	public function sethome(){
		$id = input('post.id/d');
		$ishome = input('post.ishome/d');
        if(empty($id)) {
            return json(['status'=>0,'msg'=>'参数错误']);
        }

		Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('ishome',$ishome)->update(['ishome'=>0]);
		Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('id',$id)->update(['ishome'=>$ishome]);
		\app\common\System::plog('设置设计页面为主页'.$id);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//取消首页
	public function rehome(){
		$id = input('post.id/d');
        if(empty($id)) {
            return json(['status'=>0,'msg'=>'参数错误']);
        }
		Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('id',$id)->update(['ishome'=>0]);
        \app\common\System::plog('取消设计页面为主页'.$id);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//复制
	public function copy(){
		$id = input('post.id/d');
        if(empty($id)) {
            return json(['status'=>0,'msg'=>'参数错误']);
        }

        $type = $this->type;
        $where = [];
        $where[] = ['id','=',$id];
        if(!$type){
            $where[] = ['aid','=',aid];
            $where[] = ['bid','=',bid];
            }else{
            if(false){}else{
                $where[] = ['aid','=',1];
                $where[] = ['bid','=',0];
            }
            $where[] = ['type','=',1];
        }
		$copydata = Db::name('designerpage')->where($where)->find();
        if(!$copydata){
            return json(['status'=>0,'msg'=>'页面不存在']);
        }
		$copydata['id'] = '';
        $copydata['aid'] = aid;
        $copydata['bid'] = bid;
		$copydata['ishome'] = 0;
        if($type){
            }
        //处理tab
        $content = json_decode($copydata['content'],true);
        if($content){
            foreach($content as &$cv){
                if($cv['temp'] == 'tab'){
                    $oldid = $cv['id'];
                    //生成新id
                    $cv['id'] = 'M'.date("YmdHis").rand(11111,99999);
                    //查询tab
                    $tab = Db::name('designerpage_tab')->where('tabid',$oldid)->where('aid',aid)->select()->toArray();
                    if($tab){

                        //更改tab中tabid为新id
                        foreach($tab as $tv){
                            unset($tv['id']);
                            unset($tv['createtime']);
                            unset($tv['updatetime']);

                            $tabdata = [];
                            $tabdata = $tv;
                            $tabdata['tabid']      = $cv['id'];
                            $tabdata['createtime'] = time();
                            //插入数据
                            $insert = Db::name('designerpage_tab')->insert($tabdata);
                        }
                    }
                }
                //如果是店招，则把系统logo为店铺logo
                if($cv['temp']=='shop' && bid>0){
                    $params = $cv['params'];
                    $params['bid'] = bid;
                    $shopinfo = $cv['shopinfo'];
                    $newshopinfo = Db::name('business')->where('aid',aid)->where('id',bid)->find();
                    $shopinfo['name'] = $newshopinfo['name'];
                    $shopinfo['desc'] = $newshopinfo['desc'];
                    $shopinfo['logo'] = $newshopinfo['logo'];
                    $shopinfo['tel'] = $newshopinfo['tel'];
                    $cv['shopinfo']  = $shopinfo;
                    $cv['params']  = $params;
                }
            }
            unset($cv);
            //重新赋值
            $copydata['content'] = json_encode($content);
        }

		$copydata['createtime'] = time();
		$copydata['updatetime'] = time();
		$id = Db::name('designerpage')->insertGetId($copydata);
		\app\common\System::plog('复制设计页面'.$id);
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//删除
	public function del(){
		$id = input('post.id/d');
        if(empty($id)) {
            return json(['status'=>0,'msg'=>'参数错误']);
        }
        $info = Db::name('designerpage')->where('id',$id)->where('aid',aid)->where('bid',bid)->find();
        if(empty($info)) {
            return json(['status'=>0,'msg'=>'数据不存在']);
        }
        Db::name('designerpage')->where('id',$id)->where('aid',aid)->where('bid',bid)->delete();
		\app\common\System::plog('删除设计页面'.$id);
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//文本自定义
	public function textset(){
		if(bid > 0) showmsg('无权限访问');
		if(request()->isPost()){
			$info = input('post.info/a');
			\think\facade\Cache::set('textset_'.aid,$info);
			\app\common\System::plog('设置文本自定义');
			return json(['status'=>1,'msg'=>'设置成功','url'=>true]);
		}

		$textset = \think\facade\Cache::get('textset_'.aid);
		if(!$textset) $textset = ['余额'=>'余额','积分'=>'积分','佣金'=>'佣金','优惠券'=>'优惠券','会员'=>'会员'];
		View::assign('info',$textset);
		return View::fetch();
	}
	//预览
	public function preview(){
        $aid = aid;
		$id = input('param.id/d');
        $type = $this->type;
		if($id){
            $where = [];
            $where[] = ['id','=',$id];
            if(!$type){
                $where[] = ['aid','=',aid];
            }else{
                $aid = 1;
                }
            $where[] = ['aid','=',$aid];
			$info = Db::name('designerpage')->where($where)->find();
		}

		$pagedata= $info['content'] && json_decode($info['content']) ? $info['content'] : '[]';
		$pagedata = \app\common\System::initpagecontent($pagedata,$aid,-1);
		$pageinfo= $info['pageinfo'] && json_decode($info['pageinfo']) ? $info['pageinfo'] : "[{id:'M0000000000000',temp:'topbar',params:{title:'',desc:'',img:'',kw:'',footer:'1',footermenu:'', floatico:'0',floatstyle:'right',floatwidth:'30px',floattop:'100px',floatimg:'',floatlink:''}}]";
		$sysset = getAdminSet(aid, '');
		if($info['bid']!=0){
			$business = Db::name('business')->where('aid',aid)->where('id',$info['bid'])->find();
			$sysset['name'] = $business['name'];
			$sysset['logo'] = $business['logo'];
		}
        $dc = getcustom('restaurant') ? 1 : 0;
        View::assign('dc',$dc);
		View::assign('info',$info);
		View::assign('pagedata',$pagedata);
		View::assign('pageinfo',$pageinfo);
		View::assign('sysset',$sysset);
		return View::fetch();
	}

	//选择坐标
	public function choosezuobiao(){
		return View::fetch();
	}
	//选择链接
	public function chooseurl(){
		//商品分类
		$clist = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',0)->order('sort desc,id')->select()->toArray();
		foreach($clist as $k=>$v){
			$child = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
			foreach($child as $k2=>$v2){
				$child2 = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
				$child[$k2]['child'] = $child2;
			}
			$clist[$k]['child'] = $child;
		}
		if(bid > 0){
			$clist2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',0)->order('sort desc,id')->select()->toArray();
			foreach($clist2 as $k=>$v){
				$child = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
				foreach($child as $k2=>$v2){
					$child2 = Db::name('shop_category2')->Field('id,name')->where('aid',aid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
					$child[$k2]['child'] = $child2;
				}
				$clist2[$k]['child'] = $child;
			}
		}else{
			$clist2 = [];
		}
		//商品分组
		$glist = Db::name('shop_group')->where('aid',aid)->order('sort desc,id')->select()->toArray();
		//文章分类
		$aclist = Db::name('article_category')->Field('id,name,pic')->where('aid',aid)->where('bid',bid)->where('status',1)->where('pid',0)->order('sort desc,id')->select()->toArray();
		foreach($aclist as $k=>$v){
			$aclist[$k]['child'] = Db::name('article_category')->Field('id,name,pic')->where('aid',aid)->where('status',1)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
		}
		$bclist = Db::name('business_category')->where('aid',aid)->order('sort desc,id')->select()->toArray();
		View::assign('bclist',$bclist);
		View::assign('clist',$clist);
		View::assign('clist2',$clist2);
		View::assign('glist',$glist);
		View::assign('aclist',$aclist);
        //课程分类
        $kclist = Db::name('kecheng_category')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',0)->order('sort desc,id')->select()->toArray();
        foreach($kclist as $k=>$v){
          $child = Db::name('kecheng_category')->Field('id,name')->where('aid',aid)->where('bid',bid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
          $kclist[$k]['child'] = $child;
        }
        View::assign('kclist',$kclist);
		//AI创作分组-AI工作台链接（NodeTool 聊天工作台直达 /chat?bare=1：bare 模式隐藏顶栏/侧栏外壳，仅显示「你想创建什么?」聊天界面）
		$workbenchUrl = \photo\NodeToolClient::chatUrl(aid);
		View::assign('nodetool_studio_url', $workbenchUrl ? $workbenchUrl . '?bare=1' : '');
		//应用列表（启用中的创作应用，用于选择链接弹窗「应用」分组）
		$applist = [];
		if(getcustom('photo_module')){
			$applist = Db::name('photo_app')->where('aid',aid)->where('status',1)->where('isdel',0)->order('sort desc,id asc')->field('id,code,name')->select()->toArray();
		}
		View::assign('applist',$applist);
		if(bid != 0){
			$bset = getBusinessSysset(aid);
            View::assign('bset',$bset);
			return View::fetch('chooseurl2');
		}

		$rwvideoad = ['id'=>'','givescore'=>'','givemoney'=>'0','givemoneyparent'=>'0','givetimes'=>'1','givetimestotal'=>'999'];
		$oldhrefurl = urldecode(input('param.oldhrefurl'));
		if($oldhrefurl && strpos($oldhrefurl,'rewardedVideoAd::') === 0){
			$rwvideoadId = substr($oldhrefurl,17);
			$rwvideoad = Db::name('designerpage_rwvideoad')->where('id',$rwvideoadId)->find();
		}
		if($oldhrefurl && strpos($oldhrefurl,'miniProgram::') === 0){
			$rwvideoadId = explode('|',$oldhrefurl)[3];
			$rwvideoad = Db::name('designerpage_rwvideoad')->where('id',$rwvideoadId)->find();
		}
		View::assign('rwvideoad',$rwvideoad);
		//var_dump($oldhrefurl);
        View::assign('adset_reward',$adset_reward);
        //判断小程序 授权接入还是 手动接入
       
        $appinfo = \app\common\System::appinfo(aid,'wx');

		$showmendianapply = false;
        View::assign('showmendianapply',$showmendianapply);
        View::assign('authtype',$appinfo['authtype']);
        View::assign('offlineSet',[]);
        $showpaypwd = $this->adminSet['member_paypwd_status'];
        View::assign('showpaypwd',$showpaypwd??true);
		return View::fetch();
	}
	//选择链接 用于设置多商户默认底部菜单
	public function chooseurl3(){
		//商品分类
		$clist = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',0)->order('sort desc,id')->select()->toArray();
		foreach($clist as $k=>$v){
			$child = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
			foreach($child as $k2=>$v2){
				$child2 = Db::name('shop_category')->Field('id,name')->where('aid',aid)->where('pid',$v2['id'])->order('sort desc,id')->select()->toArray();
				$child[$k2]['child'] = $child2;
			}
			$clist[$k]['child'] = $child;
		}
		//商品分组
		$glist = Db::name('shop_group')->where('aid',aid)->order('sort desc,id')->select()->toArray();
		//文章分类
		$aclist = Db::name('article_category')->Field('id,name,pic')->where('aid',aid)->where('bid',bid)->where('status',1)->where('pid',0)->order('sort desc,id')->select()->toArray();
		foreach($aclist as $k=>$v){
			$aclist[$k]['child'] = Db::name('article_category')->Field('id,name,pic')->where('aid',aid)->where('status',1)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
		}

		$bclist = Db::name('business_category')->where('aid',aid)->order('sort desc,id')->select()->toArray();
		View::assign('bclist',$bclist);
		View::assign('clist',$clist);
		View::assign('glist',$glist);
		View::assign('aclist',$aclist);
		//AI创作分组-AI工作台链接（NodeTool 聊天工作台直达 /chat?bare=1：bare 模式隐藏顶栏/侧栏外壳，仅显示「你想创建什么?」聊天界面）
		$workbenchUrl = \photo\NodeToolClient::chatUrl(aid);
		View::assign('nodetool_studio_url', $workbenchUrl ? $workbenchUrl . '?bare=1' : '');
		//应用列表
		$applist = [];
		if(getcustom('photo_module')){
			$applist = Db::name('photo_app')->where('aid',aid)->where('status',1)->where('isdel',0)->order('sort desc,id asc')->field('id,code,name')->select()->toArray();
		}
		View::assign('applist',$applist);
		return View::fetch();
	}

	public function api(){
        $areaBids = [];
        //区域代理账号登录，只可以看到他代理区域下的商品和商家
        $categroy_selmore = false;//分类多选
        $categoryseltype = input('?param.categoryseltype')?input('categoryseltype/d'):0;//单选还是多选 0：单选 1：多选
		if(input('param.op') == 'selectproduct'){//查询商品
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }

            $inbackcids = false;//是否在$backcids内
            $nowtime = time();
            $nowhm   = date('H:i');
            $where[] = Db::raw("`status`=1 or (`status`=2 and unix_timestamp(start_time)<=$nowtime and unix_timestamp(end_time)>=$nowtime) or (`status`=3 and ((start_hours<end_hours and start_hours<='$nowhm' and end_hours>='$nowhm') or (start_hours>=end_hours and (start_hours<='$nowhm' or end_hours>='$nowhm'))) )");

			$where[] = ['ischecked','=',1];
			if($_POST['kw']){
				$where[] = ['name','like','%'.$_POST['kw'].'%'];
			}
			if($_POST['cid']){
				$cid = $_POST['cid'];
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                //查询是否在$backcids内
                                if($inbackcids && !in_array($ck,$backcids)) {
                                    if(!in_array(-1,$newcids)){
                                        $newcids[] = -1;
                                    }
                                }else{
                                    $newcids[] = $ck;
                                }
                            }
                        }
                    }
                    if($newcids){
                        $chidlc = Db::name('shop_category')->where('aid',aid)->where('pid','in',$newcids)->column('id');
                    }
                    $cids = $newcids;
                }else{
                    $cid = intval($cid);
                    if($cid){
                        $chidlc = Db::name('shop_category')->where('aid',aid)->where('pid',$cid)->column('id');
                        $cids = [$cid];
                    }else{
                        $cids = [];
                    }
                }

                if($cids){
                    if($chidlc){
                        $cids = array_merge($chidlc,$cids);
                        $whereCid = '(';
                        foreach($cids as $k => $c){
                            if(count($cids) == ($k + 1))
                                $whereCid .= "find_in_set({$c},cid)";
                            else
                                $whereCid .= " find_in_set({$c},cid) or ";
                        }
                        $where[] = Db::raw($whereCid . ')');
                    }else{
                        $whereCid = [];
                        foreach ($cids as $ck => $cc) {
                            //查询是否在$backcids内
                            if($inbackcids) {
                                if(in_array($cc,$backcids)){
                                    $whereCid[] = "find_in_set({$cc},cid)";
                                }
                            }else{
                                $whereCid[] = "find_in_set({$cc},cid)";
                            }
                        }
                        if(!empty($whereCid)){
                            $where[] = Db::raw(implode(' or ',$whereCid));
                        }else{
                            $where[] = ['cid','=',0];
                        }
                    }
                }
			}else{
                }
			if($_POST['cid2']){
				$cid2 = $_POST['cid2'];
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids2 = [];
                    foreach($cid2 as $ck2=>$cv2){
                        //选择全部
                        if($ck2 == 0 && $cv2 == 'true'){
                            $newcids2 = [];
                            break;
                        }else{
                            if($cv2 == 'true'){
                                $newcids2[] = $ck2;
                            }
                        }
                    }
                    if($newcids2){
                        $chidlc2 = Db::name('shop_category2')->where('aid',aid)->where('pid','in',$newcids2)->column('id');
                        $cids2 = $newcids2;
                        if($chidlc2){
                            $cids2 = array_merge($chidlc2, $cids2);
                        }
                        $whereCid2 = '(';
                        foreach($cids2 as $k2=> $c2){
                            if(count($cids2) == ($k2+ 1))
                                $whereCid2 .= "find_in_set({$c2},cid2)";
                            else
                                $whereCid2 .= " find_in_set({$c2},cid2) or ";
                        }
                        $where[] = Db::raw($whereCid2 . ')');
                    }
                }else{
                    $cid2 = intval($cid2);
                    if($cid2 > 0){
                        $chidlc2 = Db::name('shop_category2')->where('aid',aid)->where('pid',$cid2)->column('id');
                        if($chidlc2){
                            $chidlc2 = array_merge($chidlc2, [$cid2]);
                            $whereCid2 = '(';
                            foreach($chidlc2 as $k => $c){
                                if(count($chidlc2) == ($k + 1))
                                    $whereCid2 .= "find_in_set({$c},cid2)";
                                else
                                    $whereCid2 .= " find_in_set({$c},cid2) or ";
                            }
                            $where[] = Db::raw($whereCid2 . ')');
                        }else{
                            $where[] = Db::raw("find_in_set({$cid2},cid2)");
                        }
                    }
                }
			}
			if($_POST['giddata']){
				$_string = array();
				foreach($_POST['giddata'] as $gid=>$istrue){
					$gid = strval($gid);
					if($istrue=='true'){
						if($gid == 'all'){
							$_string[] = "1=1";
						}elseif($gid == '0'){
							$_string[] = "gid is null or gid=''";
						}else{
							$_string[] = "find_in_set({$gid},gid)";
						}
					}
				}
				if(!$_string){
					$where2 = '0=1';
				}else{
					$where2 = implode(" or ",$_string);
				}
			}else{
				$where2 = '1=1';
			}
            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }else{
                        }
                }
            }else{
				$wb = true;
				if($wb){
            	    $where[] = ['bid','=',bid];
				}
			}
			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
			if(input('post.sortby/s','') == 'rand') $order = Db::raw('rand()');
            $post_proshownum = 6;
            if($_POST['proshownum'] > 0) $post_proshownum = intval($_POST['proshownum']);
            $field = 'id,bid,name,pic,sell_price,market_price,sales,price_type';
            if(getcustom('extend_exchange_card') || getcustom('extend_exchange_card_new')){
                //预售类型的不展示，用与兑换卡使用
                $where[] = ['product_type' ,'<>',11];
            }
            $result = Db::name('shop_product')->field($field)->where($where)->where($where2)->order($order)->limit($post_proshownum)->select()->toArray();
			if(!$result) $result = [];
            foreach($result as $dk=>&$dv){
                $source_type = $dv['source_source']??0;
                if($source_type ==0){
                    $gglist = Db::name('shop_guige')->where('proid',$dv['id'])->select()->toArray();
                    foreach($gglist as $gk=>$gv){
                        }
                    unset($gk);unset($gv);
                }
                }
            unset($dk);unset($dv);
			return $result;
		}
        if(input('param.op') == 'selectaitpl'){//查询AI照片模板或主题模板
            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['status','=',1];
            $type = input('post.type','template') === 'theme' ? 'theme' : 'template';
            $ids = input('post.ids');
            //自动跟随筛选条件：所属商家/模板分类/模板分组（仅自动模式传入生效，手动选择不受影响）
            $bidParam = input('post.bid','');
            $cateParam = intval(input('post.category',0));
            $groupParam = input('post.group/a',[]);
            $result = [];
            if($ids){
                $ids = json_decode($ids,true);
                if(!is_array($ids)) $ids = [];
                $ids = array_values(array_unique(array_filter(array_map('intval',$ids))));
            }
            if($type === 'theme'){
                $field = 'id,name,description,cover,base_price,included_count,extra_price';
                $query = Db::name('photo_theme')->field($field)->where($where)->where('bid',bid);
                if($ids){
                    $query->where('id','in',$ids);
                }else{
                    //自动跟随：所属商家/模板分类/模板分组筛选
                    if($bidParam !== '' && $bidParam !== null) $query->where('bid',intval($bidParam));
                    if($cateParam){
                        $themeIds = Db::name('photo_theme_category')->where('aid',aid)->where('category_id','in',$this->getAitplCateIds($cateParam))->column('theme_id');
                        $query->where('id','in',$themeIds ? $themeIds : [0]);
                    }
                    $gstr = [];
                    if($groupParam && is_array($groupParam)){
                        foreach($groupParam as $gid=>$istrue){
                            if($istrue !== true && $istrue != 'true') continue;
                            if($gid === 'all'){
                                $gstr[] = "1=1";
                            }elseif(intval($gid) == 0){
                                $gstr[] = "(gid is null or gid='')";
                            }else{
                                $gstr[] = "find_in_set(".intval($gid).",gid)";
                            }
                        }
                    }
                    if($gstr) $query->whereRaw('('.implode(' or ',$gstr).')');
                    $sortby = input('post.sortby','sort');
                    $order = 'sort desc,id asc';
                    if($sortby=='createtimedesc') $order = 'id desc';
                    if($sortby=='createtime') $order = 'id asc';
                    if($sortby=='sales') $order = 'sales desc,sort desc';
                    if($sortby=='rand') $order = Db::raw('rand()');
                    $proshownum = intval(input('post.proshownum',6));
                    if($proshownum <= 0) $proshownum = 6;
                    $query->order($order)->limit($proshownum);
                }
                $rows = $query->select()->toArray();
                //主题封面不再单独存储，回填为关联单图模板的第一张封面（与 editnew 的 themelist 同口径）
                $rows = $this->fillThemeCovers($rows);
                $themeIds = array_column($rows,'id');
                $counts = $themeIds ? Db::name('photo_theme_template')->where('aid',aid)->where('theme_id','in',$themeIds)->group('theme_id')->column('COUNT(*)','theme_id') : [];
                $map = [];
                foreach($rows as $row){
                    $row['base_price'] = floatval($row['base_price']);
                    $row['extra_price'] = floatval($row['extra_price']);
                    $row['included_count'] = intval($row['included_count']);
                    $row['template_count'] = isset($counts[$row['id']]) ? intval($counts[$row['id']]) : 0;
                    $row['price'] = $row['base_price'];
                    $row['pic'] = $row['cover'] ? PRE_URL.'/'.ltrim($row['cover'],'/') : '';
                    $row['pricetxt'] = '基础价 ¥'.number_format($row['base_price'],2).' 含'.$row['included_count'].'个';
                    $row['media_type'] = 'photo';
                    $row['category'] = 'theme';
                    $map[$row['id']] = $row;
                }
                if($ids){ foreach($ids as $tid){ if(isset($map[$tid])) $result[] = $map[$tid]; } }
                else $result = array_values($map);
            }else{
                $field = 'id,name,category,media_type,price,point_price,charge_mode,cover';
                $query = Db::name('photo_template')->field($field)->where($where);
                if($ids){
                    $query->where('id','in',$ids);
                }else{
                    //自动跟随：所属商家/模板分类筛选（photo_template 无分组与销量字段，相关条件仅主题模板支持）
                    if($bidParam !== '' && $bidParam !== null) $query->where('bid',intval($bidParam));
                    if($cateParam){
                        $query->where('cate_id','in',$this->getAitplCateIds($cateParam));
                    }
                    $sortby = input('post.sortby','sort');
                    $order = 'sort desc,id asc';
                    if($sortby=='createtimedesc') $order = 'id desc';
                    if($sortby=='createtime') $order = 'id asc';
                    if($sortby=='rand') $order = Db::raw('rand()');
                    $proshownum = intval(input('post.proshownum',6));
                    if($proshownum <= 0) $proshownum = 6;
                    $query->order($order)->limit($proshownum);
                }
                $rows = $query->select()->toArray();
                $map = [];
                foreach($rows as $row){
                    $row['pic'] = $row['cover'] ? PRE_URL.'/'.ltrim($row['cover'],'/') : '';
                    $row['price'] = floatval($row['price']);
                    $row['point_price'] = intval($row['point_price']);
                    if($row['charge_mode']=='point') $row['pricetxt'] = $row['point_price'].'积分';
                    elseif($row['price']==0) $row['pricetxt'] = '免费';
                    else $row['pricetxt'] = '¥'.$row['price'];
                    $map[$row['id']] = $row;
                }
                if($ids){ foreach($ids as $tid){ if(isset($map[$tid])) $result[] = $map[$tid]; } }
                else $result = array_values($map);
            }
            return $result;
        }
        if(input('param.op') == 'selectairecommend'){//AI推荐组件：画布预览取数（无用户上下文，通用热门排序）
            $shownum = intval(input('post.shownum',6));
            if($shownum <= 0) $shownum = 6;
            $mediatype = input('post.mediatype','all');
            return \app\common\render\AirecommendComponent::recommendRows(aid, $shownum, in_array($mediatype,['photo','video'],true)?$mediatype:'all', 0);
        }
        if(input('param.op') == 'selectRestaurantproduct'){//查询菜品
            $where = [];
            $where[] = ['aid','=',aid];
            $where[] = ['status','=',1];
            $where[] = ['ischecked','=',1];
            if($_POST['kw']){
                $where[] = ['name','like','%'.$_POST['kw'].'%'];
            }
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
            if($_POST['cid']){
                $cid = intval($_POST['cid']);
                $where[] = Db::raw("find_in_set({$cid},cid)");
            }
            if($_POST['giddata']){
                $_string = array();
                foreach($_POST['giddata'] as $gid=>$istrue){
                    if($istrue=='true'){
                        if($gid == 'all'){
                            $_string[] = "1=1";
                        }elseif($gid == '0'){
                            $_string[] = "gid is null or gid=''";
                        }else{
                            $_string[] = "find_in_set({$gid},gid)";
                        }
                    }
                }
                if(!$_string){
                    $where2 = '0=1';
                }else{
                    $where2 = implode(" or ",$_string);
                }
            }else{
                $where2 = '1=1';
            }

            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }
                }
            }else{
                $where[] = ['bid','=',bid];
            } 

            $order = 'sort desc';
            if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
            if(input('post.sortby/s','') == 'createtimedesc') $order = 'create_time desc';
            if(input('post.sortby/s','') == 'createtime') $order = 'create_time';
            if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
            if(input('post.sortby/s','') == 'rand') $order = Db::raw('rand()');
            $result = Db::name('restaurant_product')->field('id,name,pic,sell_price,market_price,sales')->where($where)->where($where2)->order($order)->limit(max(1, min(100, input('post.proshownum/d', 10))))->select()->toArray();
            if(!$result) $result = [];
            //echo M()->_sql();
            return $result;
        }
		if(input('param.op') == 'selectcollage'){//查询拼团商品
			$where = [];
			$where[] = ['aid','=',aid];
            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }
                }
            }else{
                $where[] = ['bid','=',bid];
            }
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
			$where[] = ['status','=',1];
			$where[] = ['ischecked','=',1];

			if($_POST['kw']){
				$where[] = ['name','like','%'.$_POST['kw'].'%'];
			}
			if($_POST['cid']){
				$cid = $_POST['cid'];
                //如果开启多选
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                $newcids[] = $ck;
                            }
                        }
                    }
                    if($newcids){
                        $chidlc = Db::name('collage_category')->where('aid',aid)->where('pid','in',$newcids)->select()->toArray();
                        $cids = $newcids;
                        if($chidlc){
                            foreach($chidlc as $c){
                                $cids[] = intval($c['id']);
                            }
                        }
                        $where[] = ['cid','in',$cids];
                    }
                }else{
                    $cid = intval($cid);
                    $chidlc = Db::name('collage_category')->where('aid',aid)->where('pid',$cid)->select()->toArray();
                    if($chidlc){
                        $cids = [$cid];
                        foreach($chidlc as $c){
                            $cids[] = intval($c['id']);
                        }
                        $where[] = ['cid','in',$cids];
                    }else{
                        $where[] = ['cid','=',$cid];
                    }
                }
			}
			if($_POST['giddata']){
				$_string = array();
				foreach($_POST['giddata'] as $gid=>$istrue){
					if($istrue=='true'){
						if($gid == '0'){
							$_string[] = "gid is null or gid=''";
						}else{
							$_string[] = "find_in_set({$gid},gid)";
						}
					}
				}
				if(!$_string){
					$where2 = '0=1';
				}else{
					$where2 = implode(" or ",$_string);
				}
			}else{
				$where2 = '1=1';
			}

			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
			$result = Db::name('collage_product')->field('id,bid,name,pic,sell_price,market_price,sales,teamnum')->where($where)->where($where2)->order($order)->limit(max(1, min(100, input('post.proshownum/d', 10))))->select()->toArray();
			if(!$result) $result = [];
            //echo Db::name()->getlastsql();
			return $result;
		}
        if(input('param.op') == 'selectcycle'){//查询周期购商品
            $where = [];
            $where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }
                }
            }else{
                $where[] = ['bid','=',bid];
            }
            $where[] = ['status','=',1];
            $where[] = ['ischecked','=',1];

            if($_POST['kw']){
                $where[] = ['name','like','%'.$_POST['kw'].'%'];
            }
            if($_POST['cid']){
                $cid = $_POST['cid'];
                //如果开启多选
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                $newcids[] = $ck;
                            }
                        }
                    }
                    if($newcids){
                        $chidlc = Db::name('cycle_category')->where('aid',aid)->where('pid','in',$newcids)->select()->toArray();
                        $cids = $newcids;
                        if($chidlc){
                            foreach($chidlc as $c){
                                $cids[] = intval($c['id']);
                            }
                        }
                        $where[] = ['cid','in',$cids];
                    }
                }else{
                    $cid = intval($cid);
                    $chidlc = Db::name('cycle_category')->where('aid',aid)->where('pid',$cid)->select()->toArray();
                    if($chidlc){
                        $cids = [$cid];
                        foreach($chidlc as $c){
                            $cids[] = intval($c['id']);
                        }
                        $where[] = ['cid','in',$cids];
                    }else{
                        $where[] = ['cid','=',$cid];
                    }
                }
            }
            if($_POST['giddata']){
                $_string = array();
                foreach($_POST['giddata'] as $gid=>$istrue){
                    if($istrue=='true'){
                        if($gid == '0'){
                            $_string[] = "gid is null or gid=''";
                        }else{
                            $_string[] = "find_in_set({$gid},gid)";
                        }
                    }
                }
                if(!$_string){
                    $where2 = '0=1';
                }else{
                    $where2 = implode(" or ",$_string);
                }
            }else{
                $where2 = '1=1';
            }

            $order = 'sort desc';
            if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
            if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
            if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
            if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
            $field = 'id,name,pic,sell_price,market_price,sales,ps_cycle';
            $result = Db::name('cycle_product')->field($field)->where($where)->where($where2)->order($order)->limit(max(1, min(100, input('post.proshownum/d', 10))))->select()->toArray();
          if($result){
              foreach($result as $key=>&$val){
                  $ps_cycle = ['1' => '每日一期','2' => '每周一期' ,'3' => '每月一期'];
                  $val['pspl'] = $ps_cycle[$val['ps_cycle']];
              }
          }
            if(!$result) $result = [];
            //echo Db::name()->getlastsql();
            return $result;
        }
		if(input('param.op') == 'selectluckycollage'){//查询幸运拼团商品
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }
                }
            }else{
				$wb = true;
				if($wb){
					$where[] = ['bid','=',bid];
				}
            }
			$where[] = ['status','=',1];
			$where[] = ['ischecked','=',1];

			if($_POST['kw']){
				$where[] = ['name','like','%'.$_POST['kw'].'%'];
			}
			if($_POST['cid']){
				$cid = $_POST['cid'];
                //如果开启多选
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                $newcids[] = $ck;
                            }
                        }
                    }
                    if($newcids){
                        $chidlc = Db::name('lucky_collage_category')->where('aid',aid)->where('pid','in',$newcids)->select()->toArray();
                        $cids = $newcids;
                        if($chidlc){
                            foreach($chidlc as $c){
                                $cids[] = intval($c['id']);
                            }
                        }
                        $where[] = ['cid','in',$cids];
                    }
                }else{
                    $cid = intval($cid);
                    $chidlc = Db::name('lucky_collage_category')->where('aid',aid)->where('pid',$cid)->select()->toArray();
                    if($chidlc){
                        $cids = [$cid];
                        foreach($chidlc as $c){
                            $cids[] = intval($c['id']);
                        }
                        $where[] = ['cid','in',$cids];
                    }else{
                        $where[] = ['cid','=',$cid];
                    }
                }
			}
			if($_POST['giddata']){
				$_string = array();
				foreach($_POST['giddata'] as $gid=>$istrue){
					if($istrue=='true'){
						if($gid == '0'){
							$_string[] = "gid is null or gid=''";
						}else{
							$_string[] = "find_in_set({$gid},gid)";
						}
					}
				}
				if(!$_string){
					$where2 = '0=1';
				}else{
					$where2 = implode(" or ",$_string);
				}
			}else{
				$where2 = '1=1';
			}

			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
			$result = Db::name('lucky_collage_product')->field('id,name,pic,sell_price,market_price,sales,teamnum,gua_num,fy_money,fy_money_val,fy_type')->where($where)->where($where2)->order($order)->limit(max(1, min(100, input('post.proshownum/d', 10))))->select()->toArray();
			foreach($result as $k=>$r){
				$result[$k]['money'] = $r['fy_money_val'];
				if($r['fy_type']==1){
					$result[$k]['money'] = $r['sell_price']*$r['fy_money'];
				}

			}
			if(!$result) $result = [];

			return $result;
		}
		if(input('param.op') == 'selectkanjia'){//查询砍价商品
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }
                }
            }else{
                $where[] = ['bid','=',bid];
            }
			$where[] = ['status','=',1];
			$where[] = ['ischecked','=',1];

			if($_POST['kw']){
				$where[] = ['name','like','%'.$_POST['kw'].'%'];
			}

			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
            $field = 'id,aid,bid,name,pic,sell_price,min_price,sales';
            $limitstatus = true;//查询时是否有查询数量限制
            $result = Db::name('kanjia_product')->field($field)->where($where)->order($order);
            if($limitstatus){
                $result = $result ->limit(intval($_POST['proshownum']));
            }
            $result = $result ->select()->toArray();
			if(!$result) $result = [];
            foreach($result as $k2=>$v2){
                }
            return $result;
		}
		if(input('param.op') == 'selectseckill'){//查询秒杀商品
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }
                }
            }else{
                $where[] = ['bid','=',bid];
            }
			$where[] = ['status','=',1];
			$where[] = ['ischecked','=',1];

			if($_POST['kw']){
				$where[] = ['name','like','%'.$_POST['kw'].'%'];
			}

            $set = Db::name('seckill_sysset')->where('aid',aid)->find();

            $nowtime = time();
            $duration = $set['duration'];
            $qstart_time = $nowtime-$duration*3600;
            if($_POST['showrange']){
                // 显示范围
                if($_POST['showrange'] == 1){
                    // 进行中
                    $where[] = ['starttime','between',[$qstart_time,$nowtime]];
                }elseif($_POST['showrange'] == 2){
                    // 未开始
                    $where[] = ['starttime','>',$nowtime];
                }else{
                    // 全部
                    $where[] = ['starttime','>',$qstart_time];
                }
            }else{
                // 全部
                $where[] = ['starttime','>',$qstart_time];
            }
               

			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
            if(input('post.sortby/s','') == 'starttime') $order = 'starttime asc';
			$result = Db::name('seckill_product')->field('id,name,pic,sell_price,market_price,sales,stock,seckill_date,seckill_time,starttime')->where($where)->order($order)->limit(max(1, min(100, input('post.proshownum/d', 10))))->select()->toArray();
			if(!$result) $result = [];

            foreach($result as $k2=>$v2){
                //倒计时
                $seckill_endtime = $v2['starttime'] + $duration * 3600;
                if($seckill_endtime < $nowtime) {//已结束
                    $result[$k2]['seckill_status'] = 2;
                    $result[$k2]['hour'] = 0;
                    $result[$k2]['minute'] = 0;
                    $result[$k2]['second'] = 0;
                }else{
                    if($v2['starttime'] > $nowtime){ //未开始
                        $result[$k2]['seckill_status'] = 0;
                        $lefttime = $v2['starttime'] - $nowtime;
                        $result[$k2]['hour'] = floor($lefttime / 3600);
                        $result[$k2]['minute'] = floor(($lefttime - $result[$k2]['hour'] * 3600) / 60);
                        $result[$k2]['second'] = $lefttime - ($result[$k2]['hour'] * 3600) - ($result[$k2]['minute'] * 60);
                        //带天数
                        $result[$k2]['day'] = floor($lefttime / 86400);
                        $result[$k2]['day_hour'] = floor(($lefttime - $result[$k2]['day'] * 86400) / 3600);
                    }else{ //进行中
                        $result[$k2]['seckill_status'] = 1;
                        $lefttime = $seckill_endtime - $nowtime;
                        $result[$k2]['hour'] = floor($lefttime / 3600);
                        $result[$k2]['minute'] = floor(($lefttime - $result[$k2]['hour'] * 3600) / 60);
                        $result[$k2]['second'] = $lefttime - ($result[$k2]['hour'] * 3600) - ($result[$k2]['minute'] * 60);//带天数
                        $result[$k2]['day'] = floor($lefttime / 86400);
                        $result[$k2]['day_hour'] = floor(($lefttime - $result[$k2]['day'] * 86400) / 3600);
                    }
                }
            }
			return $result;
		}

		if(input('param.op') == 'selectscoreshop'){//查询积分兑换商品
            
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
			if(input('?param.bid') && input('param.bid')!==''){
				$where[] = ['bid','=',input('param.bid/d')];
			}
			$where[] = ['ischecked','=',1];
			$where[] = ['status','=',1];
			if($_POST['kw']){
				$where[] = ['name','like','%'.$_POST['kw'].'%'];
			}
			if($_POST['cid']){
				$cid = $_POST['cid'];
                //如果开启多选
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                $newcids[] = $ck;
                            }
                        }
                    }
                    
                    if($newcids){
                        $chidlc = Db::name('scoreshop_category')->where('aid',aid)->where('pid','in',$newcids)->select()->toArray();
                        $cids = $newcids;
                        if($chidlc){
                            foreach($chidlc as $c){
                                $cids[] = intval($c['id']);
                            }
                        }
                        $where[] = ['cid','in',$cids];
                    }
                }else{
                    $cid = intval($cid);
                    $chidlc = Db::name('scoreshop_category')->where('aid',aid)->where('pid',$cid)->select()->toArray();
                    if($chidlc){
                        $cids = [$cid];
                        foreach($chidlc as $c){
                            $cids[] = intval($c['id']);
                        }
                        $where[] = ['cid','in',$cids];
                    }else{
                        $where[] = ['cid','=',$cid];
                    }
                }
			}
			if($_POST['giddata']){
				$_string = array();
				foreach($_POST['giddata'] as $gid=>$istrue){
					if($istrue=='true'){
						if($gid == '0'){
							$_string[] = "gid is null or gid=''";
						}else{
							$_string[] = "find_in_set({$gid},gid)";
						}
					}
				}
				if(!$_string){
					$where2 = '0=1';
				}else{
					$where2 = implode(" or ",$_string);
				}
			}else{
				$where2 = '1=1';
			}

			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
            $field = 'id,name,pic,sell_price,score_price,money_price,sales';
            $result = Db::name('scoreshop_product')->field($field)->where($where)->where($where2)->order($order)->limit(max(1, min(100, input('post.proshownum/d', 10))))->select()->toArray();
			if($result){
                foreach($result as &$dv){
                    }
                unset($dv);
            }else{
                $result = [];
            }
			return $result;
		}

		if(input('param.op') == 'selecttuangou'){//查询团购商品
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }
                }
            }else{
                $where[] = ['bid','=',bid];
            }
			$where[] = ['status','=',1];
			$where[] = ['ischecked','=',1];

			if($_POST['kw']){
				$where[] = ['name','like','%'.$_POST['kw'].'%'];
			}
			if($_POST['cid']){
				$cid = $_POST['cid'];
                //如果开启多选
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                $newcids[] = $ck;
                            }
                        }
                    }
                    if($newcids){
                        $chidlc = Db::name('tuangou_category')->where('aid',aid)->where('pid','in',$newcids)->select()->toArray();
                        $cids = $newcids;
                        if($chidlc){
                            foreach($chidlc as $c){
                                $cids[] = intval($c['id']);
                            }

                        }
                        $where[] = ['cid','in',$cids];
                    }
                }else{
                    $cid = intval($cid);
                    $chidlc = Db::name('tuangou_category')->where('aid',aid)->where('pid',$cid)->select()->toArray();
                    if($chidlc){
                        $cids = [$cid];
                        foreach($chidlc as $c){
                            $cids[] = intval($c['id']);
                        }
                        $where[] = ['cid','in',$cids];
                    }else{
                        $where[] = ['cid','=',$cid];
                    };
                }
			}

			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
			$result = Db::name('tuangou_product')->field('id,name,pic,sell_price,market_price,sales,pricedata')->where($where)->order($order)->limit(max(1, min(100, input('post.proshownum/d', 10))))->select()->toArray();
			if(!$result) $result = [];
			foreach($result as $k2=>$v2){
				$buynum = $v2['sales'];
				$pricedata = json_decode($v2['pricedata'],true);
				$nowpricedata = array('num'=>0,'money'=>$v2['sell_price']);
				foreach($pricedata as $k3=>$v3){
					if($buynum >= $v3['num']){
						$nowpricedata = $v3;
					}
				}
				$v2['sell_price'] = $nowpricedata['money'];
				$minpricedata = end($pricedata);
				$min_price = $minpricedata['money'];
				$v2['min_price'] = $min_price;
				$result[$k2] = $v2;
			}
			//echo Db::name()->getlastsql();
			return $result;
		}
		if(input('param.op') == 'selectkecheng'){//查询课程
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
			$where[] = ['status','=',1];
			if($_POST['kw']){
				$where[] = ['name','like','%'.$_POST['kw'].'%'];
			}
            if($_POST['cid']){
                $cid = $_POST['cid'];
                //如果开启多选
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                $newcids[] = $ck;
                            }
                        }
                    }
                    if($newcids){
                        $chidlc = Db::name('kecheng_category')->where('aid',aid)->where('pid','in',$newcids)->select()->toArray();
                        $cids = $newcids;
                        if($chidlc){
                            $cids = array_merge($chidlc, $cids);
                        }
                        $whereCid = '(';
                        foreach($cids as $k => $c){
                            if(count($cids) == ($k + 1))
                                $whereCid .= "find_in_set({$c},cid)";
                            else
                                $whereCid .= " find_in_set({$c},cid) or ";
                        }
                        $where[] = Db::raw($whereCid . ')');
                    }
                }else{
                    $cid = intval($cid);
                    $chidlc = Db::name('kecheng_category')->where('aid',aid)->where('pid',$cid)->column('id');
                    if($chidlc){
                        $chidlc = array_merge($chidlc, [$cid]);
                        $whereCid = '(';
                        foreach($chidlc as $k => $c){
                            if(count($chidlc) == ($k + 1))
                                $whereCid .= "find_in_set({$c},cid)";
                            else
                                $whereCid .= " find_in_set({$c},cid) or ";
                        }
                        $where[] = Db::raw($whereCid . ')');
                    }else{
                        $where[] = Db::raw("find_in_set({$cid},cid)");
                    }
                }
            }
            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }
                }
            }else{
                $where[] = ['bid','=',bid];
            }

			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'join_num desc,sort desc';
			if(input('post.sortby/s','') == 'rand') $order = Db::raw('rand()');
			$result = Db::name('kecheng_list')->field('id,name,pic,price,market_price,join_num')->where($where)->order($order)->limit(max(1, min(100, input('post.proshownum/d', 10))))->select()->toArray();
			if(!$result) $result = [];
			foreach($result as $k2=>$v2){
				$result[$k2]['count'] = Db::name('kecheng_chapter')->where('kcid',$v2['id'])->where('status',1)->count();
			}
			return $result;
		}
		if(input('param.op') == 'selectarticle'){//查询文章
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
			$where[] = ['bid','=',input('param.bid/d')];
			$where[] = ['status','=',1];

			if($_POST['kw']){
				$where[] = ['name','like','%'.$_POST['kw'].'%'];
			}
			if($_POST['cid']){
				$cid = $_POST['cid'];
                //如果开启多选
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                $newcids[] = $ck;
                            }
                        }
                    }
                    if($newcids){
                        $chidlc = Db::name('article_category')->where('aid',aid)->where('pid','in',$newcids)->select()->toArray();
                    }
                    $cids = $newcids;
                }else{
                    $cid = intval($cid);
                    $chidlc = Db::name('article_category')->where('aid',aid)->where('pid',$cid)->select()->toArray();
                    $cids = array($cid);
                }
                if($chidlc){
                    foreach($chidlc as $c){
                        $cids[] = intval($c['id']);
                    }
                }

                if($cids){
                    if(false){}else{
                        $where[] = ['cid','in',$cids];
                    }
                }
			}
			if($_POST['giddata']){
				$_string = array();
				foreach($_POST['giddata'] as $gid=>$istrue){
					if($istrue=='true'){
						if($gid == '0'){
							$_string[] = "gid is null or gid=''";
						}else{
							$_string[] = "find_in_set({$gid},gid)";
						}
					}
				}
				if(!$_string){
					$where2 = '1=0';
				}else{
					$where2 = implode(" or ",$_string);
				}
			}else{
				$where2 = '1=1';
			}
			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'sendtimedesc') $order = 'sendtime desc';
			if(input('post.sortby/s','') == 'sendtime') $order = 'sendtime';
			if(input('post.sortby/s','') == 'readcount') $order = 'readcount desc,sort desc';
            $field = 'id,cid,name,subname,pic,sendtime,createtime,readcount';
            $result = Db::name('article')->field($field)->where($where)->where($where2)->order($order)->limit(max(1, min(100, input('post.shownum/d', 10))))->select()->toArray();
			if(!$result) $result = array();
			//echo M()->_sql();
			$clist = Db::name('article_category')->where('aid',aid)->where('bid',bid)->select()->toArray();
			$cdata = array();
			foreach($clist as $c){
				$cdata[$c['id']] = $c['name'];
			}
			foreach($result as $k=>$v){
				$result[$k]['cname'] = $cdata[$v['cid']];
                }
			return $result;
		}
		if(input('param.op') == 'selectcoupon'){//查询优惠券
			$time = time();
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
			$where = "aid=".aid." and bid=".input('param.bid/d')." and unix_timestamp(starttime)<={$time} and unix_timestamp(endtime)>={$time}";
			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'stock') $order = 'stock desc,sort desc';
			$result = Db::name('coupon')->field('id,name,type,limit_count,money,createtime,minprice,stock')->where($where)->order($order)->limit(max(1, min(100, input('post.shownum/d', 10))))->select()->toArray();
			if(!$result) $result = [];
			return $result;
		}

		if(input('param.op') == 'selectshortvideo'){//查询短视频
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }
                }
            }else{
                $where[] = ['bid','=',bid];
            }
            if(input('param.cid')){
                $cid = input('param.cid');
                //如果开启多选
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                $newcids[] = $ck;
                            }
                        }
                    }
                    $cids = $newcids;
                    if($cids){
                        $where[] = ['cid','in',$cids];
                    }
                }else{
                    $where[] = ['cid','=',input('param.cid/d')];
                }
            }
			$where[] = ['status','=',1];
			$order = 'sort desc';
			if(input('param.sortby') == 'sort') $order = 'sort desc,id desc';
			if(input('param.sortby') == 'sendtimedesc') $order = 'createtime desc';
			if(input('param.sortby') == 'sendtime') $order = 'createtime';
			if(input('param.sortby') == 'viewnum') $order = 'view_num desc,sort desc';
			$result = Db::name('shortvideo')->field('id,name,description,coverimg,createtime,view_num,zan_num')->where($where)->order($order)->limit(input('param.shownum'))->select()->toArray();
			if(!$result) $result = array();
			foreach($result as $k=>$v){
				if($v['bid']!=0){
					$result[$k]['logo'] = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('logo');
				} else {
					$result[$k]['logo'] = $this->adminSet['logo'];
				}
			}
			return $result;
		}
		if(input('param.op') == 'selectliveroom'){//查询直播间
			$time = time();
			$where = "aid=".aid." and status=1";
			$order = 'roomId desc';
			if(input('post.sortby/s','') == 'sort') $order = 'roomId desc';
			if(input('post.sortby/s','') == 'starttimedesc') $order = 'startTime desc';
			if(input('post.sortby/s','') == 'starttime') $order = 'startTime';
			if(input('post.sortby/s','') == 'endtimedesc') $order = 'endTime desc';
			if(input('post.sortby/s','') == 'endtime') $order = 'endTime';
			if(input('post.sortby/s','') == 'rand') $order = Db::raw('rand()');
			$result = Db::name('live_room')->field("id,bid,roomId,name,coverImg,shareImg,startTime,endTime,anchorName")->where($where)->order($order)->limit(max(1, min(100, input('post.shownum/d', 10))))->select()->toArray();
			if(!$result) $result = [];
			$todaystart = strtotime(date('Y-m-d'));
			foreach($result as $k=>$v){
				$result[$k]['startTime'] = date('m-d H:i',$v['startTime']);
				$result[$k]['endTime'] = date('m-d H:i',$v['endTime']);
				$result[$k]['status'] = 1;
				if($v['startTime'] > time()){ //未开始
					$result[$k]['status'] = 0;
					if(date('Y-m-d') == date('Y-m-d',$v['startTime'])){
						$result[$k]['showtime'] = '今天'.date('H:i',$v['startTime']).'开播';
					}elseif(date('Y-m-d',time()+86400) == date('Y-m-d',$v['startTime'])){
						$result[$k]['showtime'] = '明天'.date('H:i',$v['startTime']).'开播';
					}elseif(date('Y-m-d',time()+86400*2) == date('Y-m-d',$v['startTime'])){
						$result[$k]['showtime'] = '后天'.date('H:i',$v['startTime']).'开播';
					}else{
						$result[$k]['showtime'] = date('m-d H:i',$v['startTime']).'开播';
					}
				}
				if($v['endTime'] < time()){ //已结束
					$result[$k]['status'] = 2;
				}
			}
			return $result;
		}
		if(input('param.op') == 'selectbusiness'){//查询商家
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['id','in',$areaBids];
            }
			$where[] = ['status','=',1];
            if($_POST['cid']){
                $cid = $_POST['cid'];
                //如果开启多选
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                $newcids[] = $ck;
                            }
                        }
                    }
                    $cids = $newcids;
                    if($cids){
                        $whereCid = '(';
                        foreach($cids as $k => $c){
                            if(count($cids) == ($k + 1))
                                $whereCid .= "find_in_set({$c},cid)";
                            else
                                $whereCid .= " find_in_set({$c},cid) or ";
                        }
                        $where[] = Db::raw($whereCid . ')');
                    }
                }else{
                    $cid = intval($cid);
                    $where[] = Db::raw("find_in_set({$cid},cid)");
                }
            }
			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
			if(input('post.sortby/s','') == 'scoredesc') $order = 'comment_score desc,sort desc';
			if(input('post.sortby/s','') == 'rand') $order = Db::raw('rand()');
            $field = 'id,name,cid,logo,desc,createtime,sales,address,comment_score,content,tel';
            $result = Db::name('business')->field($field)->where($where)->order($order)->limit(max(1, min(100, input('post.shownum/d', 10))))->select()->toArray();
			if(!$result) $result = [];

			$nowtime = time();
			$nowhm = date('H:i');
			foreach($result as $k=>$v){
				$statuswhere = "`status`=1 or (`status`=2 and unix_timestamp(start_time)<=$nowtime and unix_timestamp(end_time)>=$nowtime) or (`status`=3 and ((start_hours<end_hours and start_hours<='$nowhm' and end_hours>='$nowhm') or (start_hours>=end_hours and (start_hours<='$nowhm' or end_hours>='$nowhm'))) )";
				$prolist = Db::name('shop_product')->where('bid',$v['id'])->where('ischecked',1)->where($statuswhere)->field('id,pic,name,sales,market_price,sell_price')->limit(8)->order('sales desc,sort desc,id desc')->select()->toArray();
                $result[$k]['content'] = strip_tags($v['content']);
				$result[$k]['prolist'] = $prolist;

                $result[$k]['catname'] = '';
                if($v['cid']){
                    $catnames = Db::name('business_category')->where('id','in',$v['cid'])->column('name');
                    if($catnames){
                        $result[$k]['catname'] = implode(' ',$catnames);
                    }
                }
                $sales_arr = Db::name('business_sales')->where('bid','=',$v['id'])->column('total_sales','bid');
                $result[$k]['sales'] = $sales_arr[$v['bid']]?:0;
			}
			//echo M()->_sql();
			return $result;
		}

		/*查询预约服务商品*/
		if(input('param.op') == 'selectyuyue'){/*查询预约服务商品*/
			$where = [];
			$where[] = ['aid','=',aid];
            if($areaBids){
                $where[] = ['bid','in',$areaBids];
            }
            if(!bid){
                if($categroy_selmore && $categoryseltype == 1){
                    $bids = input('param.bid');
                    if($bids){
                        $newbids = [];
                        foreach($bids as $ck=>$cv){
                            //选择全部
                            if($ck == -1 && $cv == 'true'){
                                $newbids = [];
                                break;
                            }else{
                                if($cv == 'true'){
                                    $newbids[] = $ck;
                                }
                            }
                        }
                        if($newbids){
                            $where[] = ['bid','in',$newbids];
                        }
                    }
                }else{
                    if(input('param.bid')!==''){
                        $where[] = ['bid','=',input('param.bid/d')];
                    }
                }
            }else{
                $where[] = ['bid','=',bid];
            }
			$where[] = ['status','=',1];
			$where[] = ['ischecked','=',1];

			if($_POST['cid']){
				$cid = $_POST['cid'];
                //如果开启多选
                if($categroy_selmore && $categoryseltype == 1){
                    $newcids = [];
                    foreach($cid as $ck=>$cv){
                        //选择全部
                        if($ck == 0 && $cv == 'true'){
                            $newcids = [];
                            break;
                        }else{
                            if($cv == 'true'){
                                $newcids[] = $ck;
                            }
                        }
                    }
                    if($newcids){
                        $chidlc = Db::name('yuyue_category')->where('aid',aid)->where('pid','in',$newcids)->select()->toArray();
                        $cids = $newcids;
                        if($chidlc){
                            $cids = array_merge($chidlc, $cids);
                        }
                        $whereCid = '(';
                        foreach($cids as $k => $c){
                            if(count($cids) == ($k + 1))
                                $whereCid .= "find_in_set({$c},cid)";
                            else
                                $whereCid .= " find_in_set({$c},cid) or ";
                        }
                        $where[] = Db::raw($whereCid . ')');
                    }
                }else{
                    $cid = intval($cid);
                    $chidlc = Db::name('yuyue_category')->where('aid',aid)->where('pid',$cid)->column('id');
                    if($chidlc){
                        $chidlc = array_merge($chidlc, [$cid]);
                        $whereCid = '(';
                        foreach($chidlc as $k => $c){
                            if(count($chidlc) == ($k + 1))
                                $whereCid .= "find_in_set({$c},cid)";
                            else
                                $whereCid .= " find_in_set({$c},cid) or ";
                        }
                        $where[] = Db::raw($whereCid . ')');
                    }else{
                        $where[] = Db::raw("find_in_set({$cid},cid)");
                    }
                }
			}


			if($_POST['kw']){
				$where[] = ['name','like','%'.$_POST['kw'].'%'];
			}

			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
			$result = Db::name('yuyue_product')->where($where)->order($order)->limit(max(1, min(100, input('post.proshownum/d', 10))))->select()->toArray();
            $color1 = $this->adminSet['color1'];
            if($result){
                foreach($result as &$rv){
                    $rv['color1'] = $color1;

                    //自定义服务方式距上方距离
                    $rv['fwtypetop1'] = $rv['fwtypetop1wx'] = 0;
                    $rv['fwtypetop2'] = $rv['fwtypetop2wx'] = 0;
                    $rv['fwtypetop3'] = $rv['fwtypetop3wx'] = 0;
                    if($rv['fwtype']){
                        $fwtypes = explode(',',$rv['fwtype']);
                        $rv['fwtype'] = $fwtypes;
                        if(in_array(1,$fwtypes)){
                            $rv['fwtypetop2'] = 20;$rv['fwtypetop2wx']  = 40;
                            $rv['fwtypetop3'] = 20; $rv['fwtypetop3wx'] = 40;
                        }
                        if(in_array(2,$fwtypes)){
                            if($rv['fwtypetop3'] == 20){
                                $rv['fwtypetop3']= 40; $rv['fwtypetop3wx'] = 80;
                            }
                        }
                    }


                    $rv['fuwulist'] = '';
                    if($rv['fwid']){
                        $fuwulist = Db::name('yuyue_fuwu')->where('id','in',$rv['fwid'])->where('status',1)->where('aid',aid)->order('sort desc,id')->column('name');
                        $rv['fuwulist'] = $fuwulist??'';
                    }
                    $rv['opentip']   = $rv['opentip']?$rv['opentip']:'营业中';
                    $rv['noopentip'] = $rv['noopentip']?$rv['noopentip']:'休息中';
                    $rv['catnames'] = '';
                    }
                unset($rv);
            }
			if(!$result) $result = [];
			return $result;
		}

        /*查询酒店列表 lmy 20240628*/
		if(input('param.op') == 'selectHotel'){
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['status','=',1];
			if($_POST['cid']){
				$cid = $_POST['cid'];
				$cid = intval($cid);
				$chidlc = Db::name('hotel_category')->where('aid',aid)->where('pid',$cid)->column('id');
				if($chidlc){
					$chidlc = array_merge($chidlc, [$cid]);
					$whereCid = '(';
					foreach($chidlc as $k => $c){
						if(count($chidlc) == ($k + 1))
							$whereCid .= "find_in_set({$c},cid)";
						else
							$whereCid .= " find_in_set({$c},cid) or ";
					}
					$where[] = Db::raw($whereCid . ')');
				}else{
					$where[] = Db::raw("find_in_set({$cid},cid)");
				}
			}
			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
			$result = Db::name('hotel')->where($where)->order($order)->limit(max(1, min(100, input('post.shownum/d', 10))))->select()->toArray();
			foreach($result as &$r){
				$r['tag'] = explode(',',$r['tag']);
				//查询最低的房型价格
				$where = [];
				$where[] =['hotelid','=',$r['id']];
				$nowtime = time();
				$where[] = Db::raw("unix_timestamp(datetime)>=$nowtime");
				$room = Db::name('hotel_room_prices')->where($where)->field('sell_price')->order('sell_price')->find();
				//echo db('hotel_room_prices')->getlastsql();
				$r['sell_price'] = $room['sell_price'];
			}
			
			if(!$result) $result = [];
			return $result;
		}
		/*查询房型列表 lmy 20240809*/
		if(input('param.op') == 'selectHotelRoom'){
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['status','=',1];
			if($_POST['gid']){
				$gid = $_POST['gid'];
				$gid = intval($gid);
				$where[] = Db::raw("find_in_set({$gid},gid)");
			}
			if($_POST['hotelid']){
				$hotelid = $_POST['hotelid'];
				$hotelid = intval($hotelid);
				$where[] = ['hotelid','=',$hotelid];
			}
			$order = 'sort desc';
			if(input('post.sortby/s','') == 'sort') $order = 'sort desc,id desc';
			if(input('post.sortby/s','') == 'createtimedesc') $order = 'createtime desc';
			if(input('post.sortby/s','') == 'createtime') $order = 'createtime';
			if(input('post.sortby/s','') == 'sales') $order = 'sales desc,sort desc';
			if(input('post.sortby/s','') == 'stock') $order = 'stock desc';
			$result = Db::name('hotel_room')->field('id,name,pic,tag,stock,sales,isdaymoney')->where($where)->order($order)->limit(max(1, min(100, input('post.shownum/d', 10))))->select()->toArray();
			foreach($result as &$r){
				$r['tag'] = explode(',',$r['tag']);
				//查询最低的房型价格
				$where = [];
				$where[] =['roomid','=',$r['id']];
				$nowtime = time();
				$where[] = Db::raw("unix_timestamp(datetime)>=$nowtime");
				//是否有设置余额定价

				if($r['isdaymoney']==1){
					$roomprice = Db::name('hotel_room_prices')->where($where)->where('daymoney','>=','1')->field('daymoney')->order('daymoney')->find();
					if($roomprice){
						$r['sell_price'] = $roomprice['daymoney'];
					}else{
						$r['sell_price'] = 0;
					}
				}else{
					$roomprice = Db::name('hotel_room_prices')->where($where)->field('sell_price')->order('sell_price')->find();
					if($roomprice){
						$r['sell_price'] = $roomprice['sell_price'];
					}else{
						$r['sell_price'] = 0;
					}
					
				}

			}
			
			if(!$result) $result = [];
			return $result;
		}


	}

	//增加激励广告记录
	public function addRewardedVideoAd(){
		$data = [];
		$data['aid'] = aid;
		$data['type'] = input('post.type');
		$data['unitid'] = input('post.unitid');
		$data['givescore'] = input('post.givescore/d');
		$data['givemoney'] = input('post.givemoney/f');
		$data['givemoneyparent'] = input('post.givemoneyparent/f');
		$data['givetimes'] = input('post.givetimes/d');
		$data['givetimestotal'] = input('post.givetimestotal/d');
		$data['rad_url'] = input('post.rad_url');
		if(input('post.id')){
			Db::name('designerpage_rwvideoad')->where('id',input('post.id'))->update($data);
			$id = input('post.id');
            \app\common\System::plog('编辑激励广告记录'.$id);
        }else{
			$data['createtime'] = time();
			$id = Db::name('designerpage_rwvideoad')->insertGetId($data);
            \app\common\System::plog('添加激励广告记录'.$id);
        }
		return json(['status'=>1,'msg'=>'','adid'=>$id]);
	}
    //增加Adset的激励广告
    public function addAdsetReward(){

        }
	//获取小程序二维码
	public function getwxqrcode(){
		$path = input('param.path');
		$rs = \app\common\Wechat::getQRCode(aid,'wx',$path,[],bid);
		return json($rs);
	}

    /**
     * 获取支付宝小程序码
     * @author: liud
     * @time: 2024/12/10 上午11:56
     */
    public function getalipayqrcode(){
        $path = input('param.path');
        $rs = \app\common\Alipay::getQRCode(aid, $path);
        return json($rs);
    }

    //地图搜索
    public function searchFormMap(){
        $keyword = input('post.keywords');
        $lat = input('post.lat');
        $lng = input('post.lng');
        $map_type = input('post.map_type','qq');

        if(empty($keyword) || empty($lat) || empty($lng)){
            return json(['status' => 0, 'msg' => '参数错误']);
        }

        if($map_type == 'amap'){
            //高德
            $mapamap = new \app\custom\MapAmap(aid);
            $results = $mapamap->searchNearbyPlace($keyword,['type'=>'city','lat'=>$lat,'lng'=>$lng],'',1);
            //var_dump($results);
            if($results['status'] == 0 && $results['status'] == 'ENGINE_RESPONSE_DATA_ERROR 错误码：30001'){
                return json(['status' => 0, 'msg' => '地址过于模糊或不存在，请重新输入']);
            }
        }else{
            //腾讯
            $mapqq = new \app\common\MapQQ(aid);
            $results = $mapqq->searchNearbyPlace($keyword,['type'=>'city','lat'=>$lat,'lng'=>$lng],'',1);
        }

        if($results['status'] == 1){
            if(empty($results['data']) && isset($results['cluster'])){
                return json(['status' => 0, 'msg' => '请输入详细地址']);
            }
            return json(['status' => 1, 'data' => $results['data']]);
        }
        return json(['status' => 0, 'msg' => '请求失败']);
    }

    //增加模板到模板库
    public function addmaterial(){
        }
    // 返回商家分类
    public function getCategory(){

        $where = [];
        $where[] = ['aid','=',aid];
        $bid = input('param.bid');
        if(is_array($bid)){
            $newbids = [];
            foreach($bid as $ck=>$cv){
                //选择全部
                if($ck == -1 && $cv == 'true'){
                    $newbids = [];
                    break;
                }else{
                    if($cv == 'true'){
                        $newbids[] = $ck;
                    }
                }
            }
            if($newbids){
                $where[] = ['bid','in',$newbids];
            }
        }else{
            if($bid !== '')$where[] = ['bid','=',$bid];
        }
        
        $where[] = ['status','=',1];
        $shortvideo_category = db('shortvideo_category')->where($where)->order('sort desc,id')->select()->toArray();

         return json(['status' => 1, 'data' => $shortvideo_category]);
    }

    //管理城市列表
    public function designer_city(){
        }
    //列表
    public function index_city(){
        }
    public function audit(){
        }
}

