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
// | 文章管理 文章列表
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;

class Article extends Common
{
    public function initialize(){
        parent::initialize();
        $this->defaultSet();
    }
	//列表
	public function index(){
       $subtitle_status = false;
		if(request()->isAjax()){
			$page = input('param.page/d', 1);
			$limit = input('param.limit/d', 10);
			$orderfield = input('param.field/s', '');
			$ordertype = strtolower(input('param.order/s', ''));
			//排序字段白名单校验，防止注入
			$isSafeOrder = $orderfield && preg_match('/^\w+$/', $orderfield) && in_array($ordertype, ['asc', 'desc']);
			if($isSafeOrder){
				$order = $orderfield.' '.$ordertype;
			}else{
				$order = 'sort desc,id desc';
			}
			$where = array();
			$where[] = ['aid','=',aid];
			if(bid==0){
				if(input('param.bid')){
					$where[] = ['bid','=',input('param.bid')];
				}elseif(input('param.showtype')==2){
					$where[] = ['bid','>',0];
                }elseif(input('param.showtype')=='all'){
                    $where[] = ['bid','>=',0];
				}else{
					$where[] = ['bid','=',0];
				}
                }else{
				$where[] = ['bid','=',bid];
			}
			if(input('param.pid')) $where[] = ['pid','=',input('param.pid/d')];

			$name = input('param.name/s', '');
			if($name){
				if($subtitle_status){
					$where[] = ['name|subtitle','like','%'.$name.'%'];
				}else{
					$where[] = ['name','like','%'.$name.'%'];
				}
			}
			
			if(input('?param.status') && input('param.status')!=='') $where[] = ['status','=',input('param.status')];
			$cidRawSql = '';
			$cidRawBind = [];
			if(input('param.cid')) {
			    $cidtype = 1;
                if(getcustom('article_multi_category'))$cidtype = 2; 
			    if($cidtype ==1){
                    if(input('param.showtype')==2){
                        $where[] = ['pcid','=',input('param.cid')];
                    }else{
                        $cids = [input('param.cid')];
                        //查询他的一级子分类
                        $childs = Db::name('article_category')->where('pid',input('param.cid'))->column('id');
                        if($childs){
                            $cids = array_merge($cids,$childs);
                        }
                        $where[] = ['cid','in',$cids];
                    }
                }else{
                    }
            }
			if(input('param.ctime') ){
				$ctime = explode(' ~ ',input('param.ctime'));
				$where[] = ['createtime','>=',strtotime($ctime[0])];
				$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
			}
			$countQuery = Db::name('article')->where($where);
			$dataQuery = Db::name('article')->where($where);
			if($cidRawSql){
				$countQuery->whereRaw($cidRawSql, $cidRawBind);
				$dataQuery->whereRaw($cidRawSql, $cidRawBind);
			}
			$count = 0 + $countQuery->count();
			$data = $dataQuery->page($page,$limit)->order($order)->select()->toArray();
			
			$clist = Db::name('article_category')->where('aid',aid)->select()->toArray();
			$cdata = array();
		
			foreach($clist as $c){
				$cdata[$c['id']] = $c['name'];
			}
			//批量查询商户名称，避免循环内逐条查库
			$bids = [];
			foreach($data as $v){
				if($v['bid'] > 0) $bids[] = $v['bid'];
			}
			$bnames = $bids ? Db::name('business')->where('aid',aid)->where('id','in',array_unique($bids))->column('name','id') : [];
            foreach($data as $k=>$v){
				$data[$k]['cname'] = isset($cdata[$v['cid']]) ? $cdata[$v['cid']] : '';
				if($v['bid'] > 0){
					$data[$k]['bname'] = isset($bnames[$v['bid']]) ? $bnames[$v['bid']] : '';
				}else{
					$data[$k]['bname'] = '平台';
				}
				if($subtitle_status){
					$data[$k]['subtitle'] = $v['subtitle'];
				}else{
					$data[$k]['subtitle'] = '';
				}
			}    
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		//分类
		$clist = Db::name('article_category')->field('id,name')->where('aid',aid)->where('bid',bid)->where('status',1)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
		foreach($clist as $k=>$v){
			$clist[$k]['child'] = Db::name('article_category')->field('id,name')->where('aid',aid)->where('bid',bid)->where('status',1)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray(); 
		}
		View::assign('clist',$clist);
		$needcheck = getBusinessSysset(aid, 'article_check');
		View::assign('needcheck',$needcheck);
		return View::fetch();
	}
	//编辑文章
	public function edit(){
		$article_id = input('param.id/d', 0);
		if($article_id){
			if(bid == 0){
				$info = Db::name('article')->where('aid',aid)->where('id',$article_id)->find();
			}else{
				$info = Db::name('article')->where('aid',aid)->where('bid',bid)->where('id',$article_id)->find();
			}
			if(!$info) showmsg('文章不存在');
			}else{
			$info = ['id'=>'','cid'=>'','canpl'=>1,'canplrp'=>1,'showname'=>1,'showreadcount'=>1,'showsendtime'=>1,'showauthor'=>1,'readcount'=>0,'pinglun_check'=>0,'showtj'=>-1,'createtime'=>time()];
			if(bid == 0){
				$set = $this->adminSet;
			}else{
				$set = Db::name('business')->where('id',bid)->find();
			}
			$info['author'] = $set['name'];
			$info['pic'] = $set['logo'];
			$info['bid'] = bid;
		}
		if(false){}else{
			$pclist = [];
		}
		//分类
		$clist = Db::name('article_category')->Field('id,name')->where('aid',aid)->where('bid',$info['bid'])->where('status',1)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
		foreach($clist as $k=>$v){
			$clist[$k]['child'] = Db::name('article_category')->Field('id,name')->where('aid',aid)->where('bid',$info['bid'])->where('status',1)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray(); 
		}
		if($info['bid'] != 0){
			$needcheck = getBusinessSysset(aid, 'article_check');
		}else{
			$needcheck = 0;
		}
		$info['cid'] = explode(',',$info['cid']);

        View::assign('pclist',$pclist);
        View::assign('clist',$clist);
		View::assign('info',$info);
		View::assign('needcheck',$needcheck);
		View::assign('article_id',$article_id);

		return View::fetch();
	}
	//保存
	public function save(){
		$info = input('post.info/a');
		if($info['id']){
			$article = Db::name('article')->where('aid',aid)->where('id',$info['id'])->find();
			if(!$article) showmsg('文章不存在');
			if(bid != 0 && $article['bid']!=bid) showmsg('无权限操作');
			}
		$info['content'] = \app\common\Common::geteditorcontent($info['content']);
        $info['showtj'] = !empty($info['showtj']) ? implode(',',$info['showtj']) : -1;
		if(empty($info['pcid'])) $info['pcid'] = 0;
		$info['createtime'] = strtotime($info['createtime']);

        if($info['id']){
			foreach(['showname','showsubname','showreadcount','showsendtime','showauthor'] as $showfield){
				if(empty($info[$showfield])) $info[$showfield] = 0;
			}
			if(bid != 0){
				$needcheck = getBusinessSysset(aid, 'article_check');
				if($needcheck && $article['status']!=0){
					$info['status'] = 0;
				}
			}
			//禁止通过表单越权修改文章归属
			unset($info['aid'], $info['bid']);
			Db::name('article')->where('aid',aid)->where('id',$info['id'])->update($info);

            \app\common\System::plog('文章编辑 ID：'.$info['id']);
		}else{
			unset($info['id']);
			$info['aid'] = aid;
			$info['bid'] = bid;
			if(bid != 0){
				$needcheck = getBusinessSysset(aid, 'article_check');
				if($needcheck){
					$info['status'] = 0;
				}
			}

			$article_id = Db::name('article')->insertGetId($info);
            \app\common\System::plog('文章添加 ID：'.$article_id);
		}
		return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index')]);
	}
	//删除
	public function del(){
		$ids = input('post.ids/a');
		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['id','in',$ids];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		$prolist = Db::name('article')->where($where)->select()->toArray();
		if(!$prolist) return json(['status'=>0,'msg'=>'无可操作的文章']);
		foreach($prolist as $pro){
			Db::name('article')->where('id',$pro['id'])->delete();
		}
		\app\common\System::plog('文章删除'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//设置状态
	public function setst(){
		$st = input('post.st/d');
		$ids = input('post.ids/a');

		$where = [];
		$where[] = ['aid','=',aid];
		$where[] = ['id','in',$ids];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		$prolist = Db::name('article')->where($where)->select()->toArray();
		if(!$prolist) return json(['status'=>0,'msg'=>'无可操作的文章']);
		foreach($prolist as $pro){
			Db::name('article')->where('id',$pro['id'])->update(['status'=>$st]);
		}
		\app\common\System::plog('文章改状态'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//审核
	public function setcheckst(){
		if(bid!=0) return json(['status'=>0,'msg'=>'无权限操作']);
		$st = input('post.st/d');
		$id = input('post.id/d');
		$reason = input('post.reason/s', '');
		$article = Db::name('article')->where('id',$id)->where('aid',aid)->find();
		if(!$article) return json(['status'=>0,'msg'=>'无可操作的文章']);
		Db::name('article')->where('aid',aid)->where('id',$id)->update(['status'=>$st,'reason'=>$reason]);
        \app\common\System::plog('修改文章状态，ID:'.$id);
        return json(['status'=>1,'msg'=>'操作成功']);
	}
	public function choosearticle(){
		if(request()->isPost()){
			$data = Db::name('article')->where('aid',aid)->where('bid',bid)->where('id',input('post.id/d'))->find();
			return json(['status'=>1,'msg'=>'查询成功','data'=>$data]);
		}
		//分类
		$clist = Db::name('article_category')->field('id,name')->where('aid',aid)->where('bid',bid)->where('status',1)->where('pid',0)->order('sort desc,id')->select()->toArray(); 
		foreach($clist as $k=>$v){
			$clist[$k]['child'] = Db::name('article_category')->field('id,name')->where('aid',aid)->where('bid',bid)->where('status',1)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray(); 
		}
		View::assign('clist',$clist);
		return View::fetch();
	}

	//复制文章
	public function artcopy(){
		$where = [];
		$where[] = ['aid','=',aid];
		if(bid !=0){
			$where[] = ['bid','=',bid];
		}
		$where[] = ['id','=',input('post.id/d')];
		$article = Db::name('article')->where($where)->find();
		if(!$article) return json(['status'=>0,'msg'=>'文章不存在,请重新选择']);
		$data = $article;
		unset($data['id']);
		$data['name'] = '复制-'.$data['name'];
		$data['status'] = 0;
		

		$content_info = $article['content'];
		if($content_info){
			$content_info = json_decode($content_info,true);
			foreach ($content_info as $k => $v) {
				if($v['temp'] == 'tab'){
					$designerpage_tabs = Db::name('designerpage_tab')->where('tabid',$v['id'])->select();
					$new_tabid= $v['id'].time().$k;
					$content_info[$k]['id'] = $new_tabid;
					if(!empty($designerpage_tabs)){
						foreach ($designerpage_tabs as $designerpage_tab) {
							unset($designerpage_tab['id']);
							$designerpage_tab['tabid'] = $new_tabid;
							Db::name('designerpage_tab')->insert($designerpage_tab);
						}
						
					}
				}
			}
			$data['content'] = json_encode($content_info);
		}
		$newartid = Db::name('article')->insertGetId($data);

        \app\common\System::plog('复制新增文章，ID：'.$newartid);
        return json(['status'=>1,'msg'=>'复制成功','artid'=>$newartid]);
	}

	public function getUrlInfor(){
        }

    public function opengather(){
    	}
    function defaultSet(){
        $set = Db::name('article_set')->where('aid',aid)->where('bid',bid)->find();
        if(!$set){
            Db::name('article_set')->insert(['aid'=>aid,'bid'=>bid]);
        }
    }
}