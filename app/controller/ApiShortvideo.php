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

namespace app\controller;
use think\facade\Db;

class ApiShortvideo extends ApiCommon
{
	//短视频首页
	public function index(){
		$param = input('');
		$where = [];
		$where[] = ['aid','=',aid];
		$sysset = Db::name('shortvideo_sysset')->where('aid',aid)->find();
		if(input('param.bid')){
			$where[] = ['bid','=',input('param.bid')];
		}else{
			if($sysset['show_business_video'] == 0){
				$where[] = ['bid','=',0];
			}

		}
		$where[]=['status','=',1];
		if($param['cid'] && !empty($param['cid']) && $param['cid'] != 0 && $param['cid'] != 'all'){
			$where[] = ['cid','=',$param['cid']];
		}
		if(input('param.keyword')){
			$where[] = ['name|description','like','%'.input('param.keyword').'%'];
		}
		$pagenum = $param['pagenum'] ? $param['pagenum'] : 1;
		// 查询构造器
		$query = Db::name('shortvideo')->where($where);
		// 限制观看范围
		$datalist = $query->order('sort desc,zan_num desc,createtime desc')->page($pagenum,10)->select()->toArray();
		
		foreach($datalist as $k=>$v){
			if($v['view_num'] > 10000){
				$datalist[$k]['view_num'] = round($v['view_num'] / 10000,1).'W';
			}
			if($v['zan_num'] > 10000){
				$datalist[$k]['zan_num'] = round($v['zan_num'] / 10000,1).'W';
			}
            if($v['bid']!=0){
				$binfo = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->field('id,name,logo')->find();
			} else {
				if($v['mid'] > 0){
					$binfo = Db::name('member')->where('aid',aid)->where('id',$v['mid'])->field('nickname name,headimg logo')->find();
				}else{
                    $binfo = getAdminSet(aid, 'name,logo');
				}
            }
			if(!$binfo) $binfo = [];
			$datalist[$k]['binfo'] = $binfo;

			//if(!empty($v['productids'])){
			//	$shop = Db::name('shop_product')->field('id,pic,name,sales,sell_price')->where('aid',aid)->where('id',explode(',',$v['productids'])[0])->find();
			//	$datalist[$k]['proid'] = $shop['id'];
			//	$datalist[$k]['shoppic'] = $shop['pic'];
			//	$datalist[$k]['shopname'] = $shop['name'];
			//	$datalist[$k]['shopsales'] = $shop['sales'];
			//	$datalist[$k]['shopsell_price'] = $shop['sell_price'];
			//}
		}
		if($pagenum == 1){
			$where = [];
			$where[] = ['aid','=',aid];
			$where[] = ['status','=',1];
			if(input('param.bid')){
				$where[] = ['bid','=',input('param.bid')];
			}else{
				$where[] = ['bid','=',0];
			}
			$clist = Db::name('shortvideo_category')->where($where)->order('sort desc,id')->select()->toArray();

		}else{
			$clist = [];
		}

		return $this->json(['status'=>1,'datalist'=>$datalist,'clist'=>$clist,'sysset'=>$sysset,'msg'=>'获取成功']);
	}
	//短视频详情
	public function detail(){
		$firstvideo = Db::name('shortvideo')->where('aid',aid)->where('id',input('param.id'))->find();
		if(!$firstvideo || $firstvideo['status'] != 1){
			return $this->json(['status'=>-4,'msg'=>'视频不存在']);
		}
		// 限制观看范围
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['status','=',1];
		$sysset = Db::name('shortvideo_sysset')->where('aid',aid)->find();

		if(input('param.bid')){
			$where[] = ['bid','=',input('param.bid')];
		}else{
			if($sysset['show_business_video'] == 0){
				$where[] = ['bid','=',0];
			}
		}
		//$where[] = ['bid','=',$firstvideo['bid']];
		if(input('param.cid') && input('param.cid')!='all'){
			$where[] = ['cid','=',input('param.cid')];
		}
		// 查询构造器
		$query = Db::name('shortvideo')->field('*,url as src')->where($where);
		// 限制观看范围
		$allvideoList = $query->order('sort desc,zan_num desc,createtime desc')->select()->toArray();
		$beforeList = [];
		$afterList = [];
		$isin = 0;
		foreach($allvideoList as $v){
			if($v['id']==$firstvideo['id']){
				$isin = 1;
			}
			$v['award_show'] = 0;
			if($isin==1){
				$afterList[] = $v;
			}else{
				$beforeList[] = $v;
			}
		}
		$videoList = array_merge($afterList,$beforeList);

		//我赞过的视频
		$zanArr = Db::name('shortvideo_zanlog')->where('aid',aid)->where('bid',$firstvideo['bid'])->where('mid',mid)->column('vid');
		//评论数
		$commentnumList = Db::name('shortvideo_comment')->field('vid,count(1) c')->where('aid',aid)->where('bid',$firstvideo['bid'])->where('status',1)->group('vid')->select()->toArray();

		$commentnumArr = [];
		foreach($commentnumList as $k=>$v){
			$commentnumArr[$v['vid']] = $v['c'];
		}


		if($firstvideo['bid']!=0){
			$binfo = Db::name('business')->where('aid',aid)->where('id',$firstvideo['bid'])->field('id,name,logo,latitude,longitude,name,address')->find();
			if($binfo){
				$binfo['bid'] = $binfo['id'];
			}
		} else {
			if($firstvideo['mid'] > 0){
				$binfo = Db::name('member')->where('aid',aid)->where('id',$firstvideo['mid'])->field('nickname name,headimg logo')->find();
			}else{
                $binfo = getAdminSet(aid, 'name,logo');
			}
			if($binfo){
				$binfo['bid'] = 0;
			}
		}
		foreach($videoList as $k=>$v){
			if(in_array($v['id'],$zanArr)){
				$videoList[$k]['iszan'] = true;
			}else{
				$videoList[$k]['iszan'] = false;
			}
			if(false){}elseif (!getcustom('shortvideo_mount_goods') && $v['productids']){
				$proids = explode(',',$v['productids']);
				$videoList[$k]['pronum'] = count($proids);
				$field = 'id,pic,name,sales,sell_price,lvprice_data';
				$product = Db::name('shop_product')->field($field )->where('id',$proids[0])->find();
				$product = $this->formatproduct($product);
                $shopset = getShopSet(aid,'aid,hide_sales');
                if($shopset['hide_sales']==1){
                    $product['sales'] = 0;
                }
				$this->formatGoodsUrl('shop', $v['mid'], $product);
				$videoList[$k]['proid']    = $product['id'];
				$videoList[$k]['proname']  = $product['name'];
				$videoList[$k]['propic']   = $product['pic'];
				$videoList[$k]['prosales'] = $product['sales'];
				$videoList[$k]['prosell_price'] = $product['sell_price'];
				$videoList[$k]['protype']       = 'goods';
				$videoList[$k]['mounted_status'] = $product['mounted_status'];
				$videoList[$k]['detail_url'] = $product['detail_url'];
			} else if($v['gbid']){
				}else{
				$videoList[$k]['pronum'] = 0;
			}
			//评论数
			$videoList[$k]['commentnum'] = $commentnumArr[$v['id']] ? $commentnumArr[$v['id']] : 0;

            if($v['bid']!=0){
                $b_logo = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('logo');
            } else {
                if($v['mid'] > 0){
                    $b_logo = Db::name('member')->where('aid',aid)->where('id',$v['mid'])->value('headimg');
                }else{
                    $b_logo = $this->sysset['logo'];
                }
            }

			$videoList[$k]['logo'] = $b_logo ?? '';
            if($v['zan_num'] > 10000){
                $videoList[$k]['zan_num'] = round($v['zan_num'] / 10000,1).'w';
            }
			if($v['bid'] > 0){
				$videoList[$k]['tel'] = Db::name('business')->where('aid',aid)->where('id',$v['bid'])->value('tel');
			}else{
                $videoList[$k]['tel'] = $this->sysset['tel'];
			}
		}

		Db::name('shortvideo')->where('aid',aid)->where('id',$firstvideo['id'])->inc('view_num')->update();

		$rdata = [];
		$rdata['status'] = 1;
		$rdata['videoList'] = $videoList;
		$rdata['binfo'] = $binfo;
		$rdata['video_gesture'] = $sysset['video_gesture'];
		// 是否奖励重复发放
		if(false){}else {
			$rdata['award_repeat'] = 0;
		}
		$rdata['shortvideo_style'] = false;
		return $this->json($rdata);
	}
	//增加阅读数
	public function updateviewnum(){
		$id = input('param.id')?input('param.id/d'):0;
		Db::name('shortvideo')->where('aid',aid)->where('id',$id)->inc('view_num')->update();
        return json(['status'=>1]);
	}
	//获取评论数据
	public function getcommentlist(){
		$id = input('param.id/d');
		$pernum = 20;
		$pagenum = input('post.pagenum');
		if(!$pagenum) $pagenum = 1;
		$datalist = Db::name('shortvideo_comment')->where('vid',$id)->where('status',1)->page($pagenum,$pernum)->order('createtime desc')->select()->toArray();
		if(!$datalist) $datalist = array();
		foreach($datalist as $k=>$v){
			$rs = Db::name('shortvideo_comment_zanlog')->where('pid',$v['id'])->where('mid',mid)->find();
			if($rs){
				$v['iszan'] = true;
			}else{
				$v['iszan'] = false;
			}
			//回复
			$replylist = Db::name('shortvideo_comment_reply')->field('nickname,headimg,content,createtime')->where('pid',$v['id'])->where('status',1)->order('createtime')->select()->toArray();
			foreach($replylist as $k2=>$v2){
				$v2['createtime'] = getshowtime($v2['createtime']);
				$v2['content'] = $this->getshowcontent($v2['content']);
				$replylist[$k2] = $v2;
			}
			$v['replylist'] = $replylist;
			$v['content'] = $this->getshowcontent($v['content']);
			$v['createtime'] = getshowtime($v['createtime']);
			$datalist[$k] = $v;
		}
		return $this->json(['status'=>1,'data'=>$datalist]);
	}
	//点赞
	public function zan(){
		$this->checklogin();
		if(!mid){
			return $this->json(['status'=>0,'msg'=>'请先登录']);
		}
		$id = input('post.id/d');
		$detail = Db::name('shortvideo')->where('id',$id)->find();
		$zanlog = Db::name('shortvideo_zanlog')->where('vid',$id)->where('mid',mid)->find();
		if($zanlog){
            $description = '取消点赞短视频：'.$detail['name'];
			Db::name('shortvideo_zanlog')->where('vid',$id)->where('mid',mid)->delete();
			$iszan = false;
			Db::name('shortvideo')->where('id',$id)->dec('zan_num')->update();
		}else{
            $description = '点赞短视频：'.$detail['name'];
			$data = [];
			$data['aid'] = aid;
			$data['bid'] = $detail['bid'];
			$data['vid'] = $id;
			$data['mid'] = mid;
			$data['createtime'] = time();
			Db::name('shortvideo_zanlog')->insert($data);
			$iszan = true;
			Db::name('shortvideo')->where('id',$id)->inc('zan_num')->update();
		}
        $zancount = Db::name('shortvideo')->where('id',$id)->value('zan_num');
		if($zancount > 10000){
			$zancount = dd_money_format($zancount / 10000,1).'w';
		}
		return $this->json(['status'=>1,'iszan'=>$iszan,'zan_num'=>$zancount]);
	}
	//评论
	public function subpinglun(){
		$this->checklogin();
		$id = input('param.id/d');
		$hfid = input('param.hfid/d');
		$content = trim(input('param.content'));
		if(!$id){
			return $this->json(['status'=>0,'msg'=>'参数错误']);
		}
		if(!mid){
			return $this->json(['status'=>0,'msg'=>'请先登录']);
		}
		$detail = Db::name('shortvideo')->where('id',$id)->where('status',1)->find();
		if($detail['comment']==0) return $this->json(['status'=>0,'msg'=>'评论功能未开启']);
		if($content==''){
			return $this->json(['status'=>0,'msg'=>'请输入评论内容']);
		}
		if($hfid==0){
			$data = [];
			$data['aid'] = aid;
			$data['mid'] = mid;
			$data['bid'] = $detail['bid'];
			$data['vid'] = $id;
			$data['headimg'] = $this->member['headimg'];
			$data['nickname'] = $this->member['nickname'];
			$data['content'] = $content;
			$data['createtime'] = time();
			if($detail['comment_check']==1){
				$data['status'] = 0;
				$msg = '提交成功，请等待审核';
			}else{
				$data['status'] = 1;
				$msg = '发表评论成功';
			}
			Db::name('shortvideo_comment')->insert($data);
		}else{
			$data = [];
			$data['aid'] = aid;
			$data['mid'] = mid;
			$data['bid'] = $detail['bid'];
			$data['vid'] = $id;
			$data['pid'] = $hfid;
			$data['headimg'] = $this->member['headimg'];
			$data['nickname'] = $this->member['nickname'];
			$data['content'] = $content;
			$data['createtime'] = time();
			if($detail['pinglun_check']==1){
				$data['status'] = 0;
				$msg = '提交成功，请等待审核';
			}else{
				$data['status'] = 1;
				$msg = '发表评论成功';
			}
			Db::name('shortvideo_comment_reply')->insert($data);
		}

        $commentnum = Db::name('shortvideo_comment')->where('vid',$id)->where('status',1)->count();
		return $this->json(['status'=>1,'msg'=>$msg,'commentnum'=>$commentnum]);
	}
	//评论点赞
	public function pzan(){
		$this->checklogin();
		if(!mid){
			return $this->json(['status'=>0,'msg'=>'请先登录']);
		}
		$id = input('post.id/d');
		$pinglun = Db::name('shortvideo_comment')->where('id',$id)->find();
		$zanlog = Db::name('shortvideo_comment_zanlog')->where('pid',$id)->where('mid',mid)->find();
		if($zanlog){
			Db::name('shortvideo_comment_zanlog')->where('pid',$id)->where('mid',mid)->delete();
			$type = 0;
			Db::name('shortvideo_comment')->where('id',$id)->dec('zan')->update();
		}else{
			$data = [];
			$data['aid'] = aid;
			$data['bid'] = $pinglun['bid'];
			$data['pid'] = $id;
			$data['mid'] = mid;
			$data['createtime'] = time();
			Db::name('shortvideo_comment_zanlog')->insert($data);
			$type = 1;
			Db::name('shortvideo_comment')->where('id',$id)->inc('zan')->update();
		}
		$zancount = Db::name('shortvideo_comment')->where('id',$id)->value('zan');
		return $this->json(['status'=>1,'type'=>$type,'zancount'=>$zancount]);
	}
	//商品海报
	function getposter(){
		$this->checklogin();
		$post = input('post.');
		$platform = platform;
		$page = '/activity/shortvideo/detail';
		$scene = 'id_'.$post['id'].'-pid_'.$this->member['id'];
		$posterset = Db::name('admin_set_poster')->where('aid',aid)->where('type','shortvideo')->where('platform',$platform)->order('id')->find();

		$posterdata = Db::name('member_poster')->where('aid',aid)->where('mid',mid)->where('scene',$scene)->where('type','shortvideo')->where('posterid',$posterset['id'])->find();
		if(!$posterdata){
			$video = Db::name('shortvideo')->where('id',$post['id'])->find();
            $sysset = $this->sysset;
			$textReplaceArr = [
				'[头像]'=>$this->member['headimg'],
				'[昵称]'=>$this->member['nickname'],
				'[姓名]'=>$this->member['realname'],
				'[手机号]'=>$this->member['mobile'],
				'[商城名称]'=>$sysset['name'],
				'[视频名称]'=>$video['name'],
				'[视频简介]'=>$video['description'],
				'[商品图片]'=>$video['coverimg'],
			];

			$poster = $this->_getposter(aid,$video['bid'],$platform,$posterset['content'],$page,$scene,$textReplaceArr);
			$posterdata = [];
			$posterdata['aid'] = aid;
			$posterdata['mid'] = $this->member['id'];
			$posterdata['scene'] = $scene;
			$posterdata['page'] = $page;
			$posterdata['type'] = 'shortvideo';
			$posterdata['poster'] = $poster;
			$posterdata['posterid'] = $posterset['id'];
			$posterdata['createtime'] = time();
			Db::name('member_poster')->insert($posterdata);
		}
		Db::name('shortvideo')->where('id',$post['id'])->Inc('share_num',1)->update();
		return $this->json(['status'=>1,'poster'=>$posterdata['poster']]);
	}
	public function addsharenum(){
        $this->checklogin();
	    $id = input('param.id');
        Db::name('shortvideo')->where('id',$id)->Inc('share_num',1)->update();
        return $this->json(['status'=>1,'msg' => '成功']);
    }
	//商品列表
	public function getprolist(){
		$video = Db::name('shortvideo')->where('aid',aid)->where('id',input('post.id/d'))->find();
		$haveproduct = false;//是否有商品数据

		if (!getcustom('shortvideo_mount_goods')) {
			if($video['productids']){
				$haveproduct = true;
			}
		}

		if(!$haveproduct){
			return $this->json(['status'=>1,'data'=>[]]);
		}else{
			if ($video['productids']){
				$where = [];
				$where[] = ['aid','=',aid];
				$where[] = ['id','in',explode(',', $video['productids'])];
				$field = "id,pic,name,sales,market_price,sell_price,lvprice,lvprice_data,sellpoint,fuwupoint,'goods' as type";
				$datalist = Db::name('shop_product')->field($field)->where($where)->order(Db::raw('field(id,'.$video['productids'].')'))->select()->toArray();
				if(!$datalist) $datalist = [];
				$datalist = $this->formatprolist($datalist);
				if($datalist){
		            foreach($datalist as $dk=>&$dv){
		            	}
		            unset($dv);
		        }
				// 格式化商品链接
				foreach ($datalist as &$item) {
					$this->formatGoodsUrl('shop', $video['mid'], $item);
				}
			}else{
				}
			return $this->json(['status'=>1,'data'=>$datalist]);
		}
	}

	/**
	 * 格式化商品链接
	 */
	private function formatGoodsUrl($type, $mid, &$goods, $sysset = [])
	{
		$url = '';
		if ($type == 'shop') {
			$url = '/pagesM/shop/product?id=' . $goods['id'];
		} elseif ($type == 'collage') {
			$url = '/activity/collage/product?id=' . $goods['id'];
		} elseif ($type == 'kanjia') {
			$url = '/activity/kanjia/product?id=' . $goods['id'];
		} elseif ($type == 'seckill') {
			$url = '/activity/seckill/product?id=' . $goods['id'];
		} elseif ($type == 'tuangou') {
			$url = '/activity/tuangou/product?id=' . $goods['id'];
		} elseif ($type == 'yuyue') {
			$url = '/yuyue/yuyue/product?id=' . $goods['id'];
		}

		if(false){}else {
			$goods['detail_url'] = $url;
			$goods['mounted_status'] = 1;
		}
		
	}

	//评论内容显示
	function getshowcontent($content){
		$icontxtArr = ["[微笑]", "[撇嘴]", "[色]", "[发呆]", "[得意]", "[流泪]", "[害羞]", "[闭嘴]", "[睡]", "[大哭]", "[尴尬]", "[发怒]", "[调皮]", "[呲牙]", "[惊讶]", "[难过]", "[酷]", "[囧]", "[抓狂]", "[吐]", "[偷笑]", "[愉快]", "[白眼]", "[傲慢]", "[饥饿]", "[困]", "[惊恐]", "[流汗]", "[憨笑]", "[悠闲]", "[奋斗]", "[咒骂]", "[疑问]", "[嘘]", "[晕]", "[折磨]", "[衰]", "[骷髅]", "[敲打]", "[再见]", "[擦汗]", "[抠鼻]", "[鼓掌]","[糗大了]", "[坏笑]", "[左哼哼]", "[右哼哼]", "[哈欠]", "[鄙视]", "[委屈]", "[快哭了]", "[阴险]", "[亲亲]","[吓]", "[可怜]", "[菜刀]", "[西瓜]", "[啤酒]", "[篮球]", "[乒乓]", "[咖啡]", "[饭]", "[猪头]", "[玫瑰]", "[凋谢]", "[嘴唇]", "[爱心]", "[心碎]", "[蛋糕]","[闪电]", "[炸弹]", "[刀]" ,"[足球]", "[瓢虫]", "[便便]", "[月亮]", "[太阳]","[礼物]", "[拥抱]", "[强]", "[弱]", "[握手]", "[胜利]", "[抱拳]", "[勾引]", "[拳头]", "[差劲]","[爱你]","[NO]","[OK]", "[跳跳]", "[发抖]", "[怄火]", "[转圈]"];
		$imgArr = [];
		for($i=0;$i<94;$i++){
			$imgArr[] = '^wxface^'.PRE_URL.'/static/chat/wxface/'.$i.'.png'.'^wxface^';
		}
		$content = str_replace($icontxtArr,$imgArr,$content);
		$contentArr = explode('^wxface^',$content);
		$arr = [];
		foreach($contentArr as $v){
			if($v==='') continue;
			if(strpos($v,PRE_URL.'/static/chat/wxface/')===0){
				$arr[] = ['type'=>'image','content'=>$v];
			}else{
				$arr[] = ['type'=>'text','content'=>$v];
			}
		}
		return $arr;
	}

	//发布短视频
	public function uploadvideo(){
		$this->checklogin();
		$sysset = Db::name('shortvideo_sysset')->where('aid',aid)->find();
		if($sysset['can_upload'] == 0) return json(['status'=>-4,'msg'=>'发布功能未启用']);
		$sysset['upload_maxduration'] = 60;

		if(input('param.bid')){
			$bid = input('param.bid');
		}else{
			$bid = 0;
		}

		if(request()->isPost()){
			$title = input('post.title');
			$content = input('post.content');
			$pics = input('post.pics');
			$video = input('post.video');
			$cid = input('post.cid');
			$data = [];
			$data['aid'] = aid;
			$data['bid'] = $bid;
			$data['cid'] = $cid;
			$data['mid'] = mid;
			$data['name'] = $title;
			$data['description'] = $content;
			$data['coverimg'] = $pics;
			$data['url'] = $video;
			$data['createtime'] = time();
			
			if($sysset['upload_check']==1){//需要审核
				$data['status'] = 0;
				$msg = '提交成功，请等待审核';
			}else{
				$data['status'] = 1;
				$msg = '发布成功';
			}
			$id = Db::name('shortvideo')->insertGetId($data);
            return $this->json(['status'=>1,'msg'=>$msg]);
		}

		$clist = Db::name('shortvideo_category')->where('aid',aid)->where('bid',$bid)->where('status',1)->order('sort desc,id')->select()->toArray();
		$rdata = [];
		$rdata['clist'] = $clist;
		$rdata['sysset'] = $sysset;

		return $this->json($rdata);
	}

	public function goodsList()
	{
		if (!getcustom('shortvideo_mount_goods')) {
			return json(['status'=>0,'msg'=>'没有权限']);
		}

		$this->checklogin();
		$sysset = Db::name('shortvideo_sysset')->where('aid',aid)->find();
		if (empty($sysset)) {
			return json(['status'=>0,'msg'=>'没有权限']);
		}
		// 挂载商品参与范围
		$goods_gettj = explode(',', $sysset['goods_gettj']);
		if (!($sysset['goods_status'] == 1 && $sysset['goods_types'] != '' && (in_array('-1', $goods_gettj) || in_array($this->member['levelid'], $goods_gettj)))) {
			return json(['status'=>0,'msg'=>'没有权限']);
		}
		// 受支持的商品类型
		$goods_types = explode(',', $sysset['goods_types']);
		// 商品类型
		$goodsType = input('goodsType');
		if (!in_array($goodsType, $goods_types)) {
			return json(['status'=>0,'msg'=>'没有权限']);
		}
		$pagesize = input('pagesize', 10);
		$page = input('page', 1);
		$where = [];
		$where[] = ['aid', '=', aid];
		// 如果是多商户入口，仅显示多商品商品
		if (bid > 0) {
			// 关闭多商户商品
			if ($sysset['goods_business']==0) {
				return json(['status'=>1,'list'=>[],'hasMore'=>false]);
			}
			$where[] = ['bid', '=', bid];
		} else {
			// 关闭多商户商品
			if ($sysset['goods_business']==0) {
				$where[] = ['bid', '=', 0];
			}
		}
		// 仅显示上架的商品
		$where[] = ['status', '=', 1];
		// 搜索关键字
		$keyword = input('keyword');
		if ($keyword !== '') {
			$where[] = ['name', 'like', "%{$keyword}%"];
		}
		// 排序
		if (input('orderField') && input('orderDirection')) {
			$order = input('orderField') . ' ' . input('orderDirection') . ',sort desc,id desc';
		} else {
			$order = 'sort desc,id desc';
		}
		$count = Db::name("{$goodsType}_product")->where($where)->count();
		$list = Db::name("{$goodsType}_product")->where($where)->order($order)->page($page, $pagesize)->select()->toArray();
		// 是否开启分销
		$commissionOpen = true;
		// 预约服务分销开关
		if ($goodsType == 'yuyue' && !getcustom('yuyue_commission')) {
			$commissionOpen = false;
		}
		// 预约服务分销开关
		if ($goodsType == 'kanjia' && !getcustom('kanjia_commission')) {
			$commissionOpen = false;
		}
		foreach ($list as &$item) {
            if($goodsType == 'seckill'){
                $seckill_start_date = strtotime($item['seckill_date']) + $item['seckill_time']*3600;
                $item['seckill_start_date'] = formatDateTime($seckill_start_date); //格式化日期
            }
			$item['formattedCommission'] = $commissionOpen ? $this->formatGoodsCommission($sysset, $item) : '';
		}
		$hasMore = $count > $pagesize * $page;
		return json(['status'=>1,'list'=>$list,'hasMore'=>$hasMore]);
	}

	private function formatGoodsCommission($sysset, $goods)
	{
		// 无佣金
		if (empty($sysset['goods_commission']) || $sysset['goods_commission'] == 2 || $goods['commissionset'] == -1) {
			return '';
		}
		// 更改分销受益人
		if (!empty($sysset['goods_commission_member']) && $sysset['goods_commission_member'] == 1) {
			$pid = mid;
		} else {
			return '';

		}
		if($pid){
			$parent1 = Db::name('member')->where('aid',aid)->where('id',$pid)->find();
			if($parent1){
				$agleveldata1 = Db::name('member_level')->where('aid',aid)->where('id',$parent1['levelid'])->find();
				if($agleveldata1['can_agent']==0){
					return '';
				}
			} else {
				return '';
			}
		}

		if($goods['commissionset']==1){//按商品设置的分销比例
			$commissiondata = json_decode($goods['commissiondata1'],true);
			if($commissiondata){
				if($agleveldata1) return '￥' . dd_money_format($commissiondata[$agleveldata1['id']]['commission1'] * $goods['sell_price'] * 0.01);
			}
		}elseif($goods['commissionset']==2){//按固定金额
			$commissiondata = json_decode($goods['commissiondata2'],true);
			if($commissiondata){
				if($agleveldata1) return '￥' . dd_money_format($commissiondata[$agleveldata1['id']]['commission1']);
			}
		}elseif($goods['commissionset']==3){//提成是积分
			$commissiondata = json_decode($goods['commissiondata3'],true);
			if($commissiondata){
				if($agleveldata1) return dd_score_format($commissiondata[$agleveldata1['id']]['commission1']) . t('积分');
			}
		}else{ //按会员等级设置的分销比例
			if($agleveldata1){
				if($agleveldata1['commissiontype']==1){ //固定金额按单
					return '￥' . dd_money_format($agleveldata1['commission1']);	
				}else{
					return '￥' . dd_money_format($agleveldata1['commission1'] * $goods['sell_price'] * 0.01);
				}
			}
		}

		return '';
	}

	//我的发表记录
	public function myupload(){
		$this->checklogin();
		$where[] = ['aid', '=', aid];
        $where[] = ['mid', '=', mid];
		$st = input('param.st');
		if(!input('?param.st') || input('param.st') === ''){
			$st = 'all';
		}
        if(input('param.keyword')) $where[] = ['name|description', 'like', '%'.input('param.keyword').'%'];

        $countall = Db::name('shortvideo')->where($where)->count();
        $count0 = Db::name('shortvideo')->where(array_merge($where,[['status', '=', 0]]))->count();
        $count1 = Db::name('shortvideo')->where(array_merge($where,[['status', '=', 1]]))->count();

        if($st == 'all'){

        }elseif($st == '0'){
            $where[] = ['status', '=', 0];
        }elseif($st == '1'){
            $where[] = ['status', '=', 1];
        }
		$pernum = 20;
		$pagenum = input('post.pagenum');
		if(!$pagenum) $pagenum = 1;
		$datalist = Db::name('shortvideo')->where($where)->page($pagenum,$pernum)->order('sort desc,id desc')->select();
		if(!$datalist) $datalist = array();
		// if(request()->isAjax()){
		// 	return ['status'=>1,'data'=>$datalist];
		// }
		$rdata = [];
		$rdata['countall'] = $countall;
		$rdata['count0'] = $count0;
		$rdata['count1'] = $count1;
		$rdata['datalist'] = $datalist;
		$rdata['st'] = $st;
		return $this->json($rdata);
	}
	//上下架
	public function myuploadsetst(){
		$this->checklogin();
		$st = input('post.st/d');
		$id = input('post.id/d');
		Db::name('shortvideo')->where('aid',aid)->where('mid',mid)->where('id',$id)->update(['status'=>$st]);
		return $this->json(['status'=>1,'msg'=>'操作成功']);
	}
	//商品删除
	public function myuploaddel(){
		$this->checklogin();
		$id = input('post.id/d');
		$rs = Db::name('shortvideo')->where('aid',aid)->where('mid',mid)->where('id',$id)->delete();
		return $this->json(['status'=>1,'msg'=>'操作成功']);
	}
	public function playEnd(){
      $id = input('post.id/d');
      $info = Db::name('shortvideo')->where('aid',aid)->where('id',$id)->find();
      if(empty($info)){
        return $this->json(['status'=>0,'msg'=>'视频不存在']);
      }
      $res_data = [
          'award_msg'=>'',
          'award_data'=>[]
      ];
      $has_more = 0;
      //视频看完奖励结算
              return $this->json(['status'=>1,'msg'=>'ok', 'award_msg'=>$res_data['award_msg'], 'award_data'=>$res_data['award_data'],'has_more'=>$has_more]);
  }

	public function addlook($id = 0,$jindu = 0,$addnum = false){
		}

	public function getshareinfor(){
		}

    //视频播放完成是否可得奖励
    public function playEndAward()
    {
      return $this->json(['status'=>1,'data'=>[]]);
    }
    //转发好友观看视频获得奖励
    public function getAward()
    {
	    return $this->json(['status'=>1,'msg'=>'']);
    }
}
