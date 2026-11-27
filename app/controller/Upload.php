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
// | 文件上传
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;
class Upload extends Common
{
    public $PRE_URL = PRE_URL;//本地域名
    public function initialize(){
        parent::initialize();
        }

	public function group(){
		$groupArr = Db::name('admin_upload_group')->where('aid',aid)->where('uid',$this->uid)->where('pid',0)->order('sort desc,createtime')->column('id,name');
		if($groupArr){
            foreach ($groupArr as $k => $item){
                $children = Db::name('admin_upload_group')->where('aid',aid)->where('uid',$this->uid)->where('pid',$item['id'])->order('sort desc,createtime')->column('id,name');
                $groupArr[$k]['children'] = $children ? $children : [];
            }
        }
        return json(['status'=>1,'data'=>$groupArr]);
	}
	public function addgroup(){
        $pid = input('param.pid');
		$data = [];
		$data['aid'] = aid;
		$data['uid'] = $this->uid;
		$data['createtime'] = time();
		$data['name'] = input('param.name');
        $data['pid'] = $pid ? $pid : 0;
        $id = Db::name('admin_upload_group')->insertGetId($data);
        \app\common\System::plog('创建图片分组'. '，ID：'.$id);
        $item = Db::name('admin_upload_group')->where('id', $id)->find();
		return json(['status'=>1,'msg'=>"创建成功",'data'=>$item]);
	}
	public function editgroup(){
		$data['name'] = input('param.name');
		Db::name('admin_upload_group')->where('aid',aid)->where('uid',$this->uid)->where('id',input('param.gid/d'))->update(['name'=>input('param.name')]);
        \app\common\System::plog('编辑图片分组'. '，ID：'.input('param.gid/d'));
		return json(['status'=>1,'msg'=>'修改成功']);
	}
	public function delgroup(){
		Db::name('admin_upload_group')->where('aid',aid)->where('uid',$this->uid)->where('id',input('param.gid/d'))->delete();
        \app\common\System::plog('删除图片分组'. '，ID：'.input('param.gid/d'));
        return json(['status'=>1,'msg'=>'删除成功']);
	}
	public function changegroup(){
		Db::name('admin_upload')->where('aid',aid)->where('id','in',input('param.ids'))->update(['gid'=>input('param.gid/d')]);
        \app\common\System::plog('移动图片分组'. '，ID：'.input('param.gid/d'));
		return json(['status'=>1,'msg'=>'移动成功']);
	}
	//上传
    public function index(){
		$file = request()->file('file');
        $path_type = input('param.path_type');//值为temp时上传到临时目录
		if($file){
			$remote = getSysset('remote');
			$maxwidth = ($remote['thumb']==1 ? $remote['thumb_width'] : 0);
			$maxheight = ($remote['thumb']==1 ? $remote['thumb_height'] : 0);
			$thumb_quality = $remote['thumb_quality'] ?? 100;//图片质量
			try {
			    $upload_type =config('app.upload_type');
			    validate(['file'=>['fileExt:'.$upload_type]])->check(['file' => $file]);
                // 服务端 MIME 检测：防止扩展名伪造
                $tmpPath = \app\common\UploadSecurity::getRealPath($file);
                if ($tmpPath === false || !\app\common\UploadSecurity::validateMime($tmpPath, strtolower($file->getOriginalExtension()))) {
                    return json(['status'=>0,'msg'=>'文件类型不合法']);
                }
                $rinfo = [];
                $rinfo['extension'] = strtolower($file->getOriginalExtension());
                $rinfo['name'] = $file->getOriginalName();
                $rinfo['bsize'] = $file->getSize();
                $filesizeMb = $rinfo['bsize']/1024/1024;
                $rinfo['hash'] = $file->sha1();
                //校验文件大小超出超过限制
                $other_param = input('other_param')?input('other_param'):'';
                $putPath = ''.aid;
                if($other_param == 'designerpage') $putPath .= '/designerpage';
                if($path_type == 'temp'){
                    //上传到临时目录
                    $savename = \think\facade\Filesystem::disk('temp')->putFile($putPath,$file);//上传目录增加aid
                    $file_remote=$filepath = 'runtime/temp/'.str_replace("\\",'/',$savename);
                }else{
                    $savename = \think\facade\Filesystem::putFile($putPath,$file);//上传目录增加aid
                    $file_remote=$filepath = 'upload/'.str_replace("\\",'/',$savename);
                }

				$maxwidth = input('post.maxwidth') ? input('post.maxwidth') : $maxwidth;
				$maxheight = input('post.maxheight') ? input('post.maxheight') : $maxheight;
				// 压缩标识
				$is_yasuo = 0;
				if(in_array($rinfo['extension'],config('app.upload_type_image_arr'))) {
					$size = getimagesize(ROOT_PATH.$filepath);
					if($size !== false){
						$rinfo['width'] = $size[0];
						$rinfo['height'] = $size[1];
					}else{
						$rinfo['width'] = 0;
						$rinfo['height'] = 0;
					}
					if($maxwidth > 0 && $maxheight > 0){
						if($rinfo['width'] > $maxwidth || $rinfo['height'] > $maxheight){
							$image = \think\Image::open(ROOT_PATH.$filepath);
							$filepath = substr($filepath,0,strlen($filepath) - strlen($rinfo['extension']) - 1).'_thumb.'.$rinfo['extension'];
							$image->thumb($maxwidth,$maxheight)->save(ROOT_PATH.$filepath,null,$thumb_quality);
							$size = getimagesize(ROOT_PATH.$filepath);
							if($size !== false){
								$rinfo['width'] = $size[0];
								$rinfo['height'] = $size[1];
							}
							$is_yasuo = 1;
						}
					}else{
                        }
				}

                $insert = array(
                    'aid' => $this->aid,
                    'bid' => bid,
                    'uid' => $this->uid,
                    'name' => '',
                    'dir' => date('Ymd'),
                    'url' => '',
                    'type' => 'jpg',
                    'width' => '',
                    'height' => '',
                    'bsize' => $rinfo['bsize'],
                    'hash' => $rinfo['hash'],
                    'createtime' => time(),
                    'gid'=> cookie('browser_gid') && cookie('browser_gid')!='-1' ? cookie('browser_gid') : '0'
                );
                $insert['other_param'] = $other_param??'';
				$rinfo['url'] = $this->PRE_URL.'/'.$filepath;
                $file_id = '';
				if(getcustom('wx_channels') ){
				    //上传到微信资质图片
                    if($other_param=='channels_qua'){
                        $appid = \app\common\WxChannels::defaultApp(aid,bid);
                        $res = \app\common\WxChannels::uploadQualification(aid,bid, $appid, $rinfo['url'],'',$this->PRE_URL);
                        if($res['status']==1){
                            $file_id = $res['file_id'];
                        }else{
                            return $res;
                        }
                        $insert['channels_file_id'] = $file_id;
                    }
                }
                $type_no = false;
                if(!in_array($rinfo['extension'],config('app.upload_type_no_oss_arr')) || $type_no ){
                    $imgurl = \app\common\Pic::uploadoss($rinfo['url']);
                    if($imgurl === false){
                        return json(['status'=>0,'msg'=>'附件设置未配置或配置错误']);
                    }
                    $rinfo['url'] = $imgurl;
                    if(getcustom('wx_channels') ){
                        //上传到微信图片,获取图片链接
                        if($other_param=='channels_wx'){
                            $appid = \app\common\WxChannels::defaultApp(aid,bid);
                            $res = \app\common\WxChannels::uploadImage(aid,bid, $appid, $rinfo['url']);
                            if($res['status']==1){
                                $rinfo['url'] = $res['img_url'];
                            }else{
                                return $res;
                            }
                            $insert['channels_file_id'] = $res['img_url'];
                        }
                        //上传到微信图片,获取图片media_id
                        if($other_param=='channels_wx_mediaid'){
                            $appid = \app\common\WxChannels::defaultApp(aid,bid);
                            $res = \app\common\WxChannels::uploadImage(aid,bid, $appid, $rinfo['url'],0);
                            if(!$res['status']){
                                return $res;
                            }
                            $insert['channels_file_id'] = $res['img_url'];
                        }
                    }
                    $insert['name'] = $rinfo['name'];
                    $insert['url'] = $rinfo['url'];
                    $insert['type'] = $rinfo['extension'];
                    $insert['width'] = $rinfo['width'];
                    $insert['height'] = $rinfo['height'];
					$rinfo['id'] = Db::name('admin_upload')->insertGetId($insert);
				}
                \app\common\System::plog('上传文件：'.$rinfo['url']);
                $this->updateSizeTotal($insert);

				//开启压缩并且已经压缩了
				if($remote['thumb'] == 1 && $remote['delete_origin'] == 1 && $is_yasuo == 1){
				   	@unlink(ROOT_PATH.$file_remote);			 		 		 									 
				}
				if(false){}else{
					return json(['status'=>1,'state'=>'SUCCESS','msg'=>'上传成功','url'=>$rinfo['url'],'info'=>$rinfo,'channels_file_id'=>$file_id]);
				}
			} catch (\think\exception\ValidateException $e) {
				return json(['status'=>0,'msg'=>$e->getMessage()]);
			}
		}else{
			$errorNo = $_FILES['file']['error'];
			switch($errorNo) {
				case 1:
					$errmsg = '上传的文件超过了 upload_max_filesize 选项限制的值';break;
				case 2:
					$errmsg = '上传文件的大小超过了 HTML 表单中 MAX_FILE_SIZE 选项指定的值';break;
				case 3:
					$errmsg = '文件只有部分被上传';break;
				case 4:
					$errmsg = '没有文件被上传';break;
				case 6:
					$errmsg = '找不到临时文件夹';break;
				case 7:
					$errmsg= '文件写入失败';break;
				default:
					$errmsg = '未知上传错误！';
			}
			return json(['status'=>0,'msg'=>$errmsg]);
		}
    }

    public function updateSizeTotal($upload,$batch = false)
    {
        }

	//浏览
	public function browser(){
		$pagenum = input('param.pagenum') ? input('param.pagenum') : 1;
		$where = [];
		if(input('param.gid') != '-1'){
			$where[] = ['gid','=',input('param.gid/d')];
		}
		if(input('param.keyword') != ''){
			$where[] = ['name','like','%'.input('param.keyword').'%'];
		}
		if(input('param.sort')==1){
			$sort = 'createtime asc';
		}elseif(input('param.sort')==3){
			$sort = 'name asc';
		}elseif(input('param.sort')==4){
			$sort = 'name desc';
		}else{
			$sort = 'createtime desc';
		}
		$field = 'id,name,url,type,size,createtime,width,height,dir';
		if(getcustom('wx_channels')){
            $field .= ',channels_file_id';
		    if(input('other_param') && input('other_param') != 'designerpage'){
		        $where[] = ['other_param','=',input('other_param')];
            }
        }
		$count = Db::name('admin_upload')->field($field)->where('aid',aid)->where('uid',$this->uid)->where('isdel',0)->where('platform','ht')->where($where)->where('type','<>','pem')->count();
		$rs = Db::name('admin_upload')->field($field)->where('aid',aid)->where('uid',$this->uid)->where('isdel',0)->where('platform','ht')->where($where)->where('type','<>','pem')->order($sort)->page($pagenum,28)->select()->toArray();
		$totalpage = ceil($count/28);
		return json(['status'=>1,'isdir'=>'0','data'=>$rs,'totalpage'=>$totalpage]);
	}
	//微信素材
	public function material(){
		set_time_limit(0);
		ini_set('memory_limit','1024M');
		$type = input('param.type') ? input('param.type') : 'image';
		$page = input('param.page') ? input('param.page') : 1;
		$access_token = \app\common\Wechat::access_token(aid,'mp');
		$url = 'https://api.weixin.qq.com/cgi-bin/material/get_materialcount?access_token='.$access_token;
		//dump($url);
		$rs = request_get($url);
		$rs = json_decode($rs,true);
		//dump($rs);
		$voice_count = $rs['voice_count'];
		$video_count = $rs['video_count'];
		$image_count = $rs['image_count'];
		$news_count = $rs['news_count'];
		$count = $rs[$type.'_count'];
		//获取素材
		$url = 'https://api.weixin.qq.com/cgi-bin/material/batchget_material?access_token='.$access_token;
		//dump($url);
		$data = [];
		$data['type'] = $type;
		$data['offset'] = ($page-1)*18;
		$data['count'] = 18;
		$rs = request_post($url,jsonEncode($data));
		$rs = json_decode($rs,true);
		//dump($rs);
		$artlist = [];
		if($rs['item']){
			$artlist = $rs['item'];
			foreach($artlist as $k=>$v){
				if($type=='voice' || $type=='video'){
					$material = Db::name('mp_material')->where('aid',aid)->where('media_id',$v['media_id'])->where('type',$type)->where('endtime','>',time())->find();
					if(!$material){
						$rs = request_post('https://api.weixin.qq.com/cgi-bin/material/get_material?access_token='.$access_token,jsonEncode(['media_id'=>$v['media_id']]));
						$path = 'upload/'.aid.'/';
                        if($type=='video'){
							$url = json_decode($rs,true)['down_url'];
							$name = date('Ym/d_His').rand(1000,9999).($type=='voice'?'.mp3':'.mp4');
							if (!file_exists(dirname(ROOT_PATH.$path.$name))) {
								mk_dir(dirname(ROOT_PATH.$path.$name));
							}
							file_put_contents(ROOT_PATH.$path.$name,curl_get($url));
							$url = $this->PRE_URL.'/'.$path.$name;
						}else{
							$name = date('Ym/d_His').rand(1000,9999).($type=='voice'?'.mp3':'.mp4');
							if (!file_exists(dirname(ROOT_PATH.$path.$name))) {
								mk_dir(dirname(ROOT_PATH.$path.$name));
							}
							file_put_contents(ROOT_PATH.$path.$name,$rs);
							$url = $this->PRE_URL.'/'.$path.$name;
						}
						$artlist[$k]['url'] = $url;
						Db::name('mp_material')->insert(['aid'=>aid,'url'=>$url,'media_id'=>$v['media_id'],'type'=>$type,'createtime'=>time()]);
					}else{
						$artlist[$k]['url'] = $material['url'];
					}
				}elseif($v['url'] && $v['media_id']){
					$material = Db::name('mp_material')->where('aid',aid)->where('media_id',$v['media_id'])->where('type',$type)->where('endtime','>',time())->find();
					if(!$material){
						$picurl = \app\common\Pic::tolocal($v['url'],aid);
						$artlist[$k]['url'] = $picurl;
						Db::name('mp_material')->insert(['aid'=>aid,'url'=>$picurl,'media_id'=>$v['media_id'],'type'=>$type,'createtime'=>time()]);
					}else{
						$artlist[$k]['url'] = $material['url'];
					}
				}
			}
		}
		return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$artlist]);
	}

	//删除
	public function deletefile(){
		$list = Db::name('admin_upload')->where('aid',aid)->where('uid',$this->uid)->where('id','in',input('post.ids'))->select()->toArray();
		if($list){
            Db::name('admin_upload')->where('aid',aid)->where('uid',$this->uid)->where('id','in',input('post.ids'))->delete();
            foreach($list as $k=>$v){
                \app\common\Pic::deletepic($v['url']);
                \app\common\System::plog('删除文件：'.$v['url']);
            }
            $this->updateSizeTotal(['aid'=>aid,'bid'=>bid],true);
            return json(['status'=>1,'msg'=>'删除成功']);
        }
	}

	//图标库
	public function iconsvg(){
		$op = input('post.op/s', '');
		$domain = request()->host();

		if($op == 'init'){
			$historylist = Db::name('iconsvg_history')->field('iconid id,name,show_svg')->where(array('aid'=>aid,'uid'=>$this->uid))->limit(10)->order('createtime desc')->select();
			if(!$historylist) $historylist = [];

			$rs = \app\common\DiandaApi::iconsvg('init',$domain);
			if($rs['status']==1){
				$collection = $rs['collection'];
				$iconslist = $rs['iconslist'];
			}else{
				$collection = [];
				$iconslist = [];
			}
			return json(['clist'=>$collection,'iconslist'=>$iconslist,'historylist'=>$historylist]);
		}
		if($op == 'geticonlist'){
			$cid = input('post.cid/s', '');
			$rs = \app\common\DiandaApi::iconsvg('geticonlist',$domain,['cid'=>$cid]);
			if($rs['status']==1){
				$iconlist = $rs['iconlist'];
			}else{
				$iconlist = [];
			}
			return json(['iconlist'=>$iconlist]);
		}
		if($op == 'searchiconlist'){
			$pagenum = input('post.pagenum/d', 1);
			$keyword = input('post.keyword/s', '');

			$rs = \app\common\DiandaApi::iconsvg('geticonlist',$domain,['pagenum'=>$pagenum,'keyword'=>$keyword]);
			if($rs['status']==1){
				$iconlist = $rs['iconlist'];
			}else{
				$iconlist = [];
			}
			return json(['iconlist'=>$iconlist]);
		}
		if($op == 'geticonurl'){
			$pngdata = input('post.pngdata/s', '');
			if(empty($pngdata)){
				return json(['status'=>0,'msg'=>'图片数据为空']);
			}
			$pngdata = str_replace('data:image/png;base64,','',$pngdata);
			$pngdata = base64_decode(str_replace(' ','+',$pngdata));
			if($pngdata === false){
				return json(['status'=>0,'msg'=>'图片数据解码失败']);
			}
			// 文件大小限制 2M
			if(strlen($pngdata) > 1024 * 1024 * 2){
				return json(['status'=>0,'msg'=>'图片过大，最大2MB']);
			}

			$dir = 'upload/'.aid.'/'.date('Ym');
			if(!is_dir(ROOT_PATH.'/'.$dir)) mk_dir(ROOT_PATH.'/'.$dir,0755,true);
			$filename = date('d_His').rand(100000,999999).'.png';
			$mediapath = $dir.'/'.$filename;

			file_put_contents(ROOT_PATH.'/'.$mediapath,$pngdata);

			// 服务端 MIME 检测：校验解码后的真实文件类型
			if(!\app\common\UploadSecurity::validateMime(ROOT_PATH.'/'.$mediapath, 'png')){
				@unlink(ROOT_PATH.'/'.$mediapath);
				return json(['status'=>0,'msg'=>'文件类型不合法']);
			}

			$size = getimagesize(ROOT_PATH.'/'.$mediapath);
			$width = $size ? $size[0] : 0;
			$height = $size ? $size[1] : 0;

			$url = $this->PRE_URL.'/'.$mediapath;
			$url = \app\common\Pic::uploadoss($url);
			$adata = [];
			$adata['aid'] = aid;
			$adata['uid'] = $this->uid;
			$adata['iconid'] = input('post.iconid/s', '');
			$adata['name'] = input('post.name/s', '');
			$adata['show_svg'] = input('post.show_svg/s', '');
			$adata['pngurl'] = $url;
			$adata['createtime'] = time();
			Db::name('iconsvg_history')->insert($adata);

			Db::name('admin_upload')->insertGetId(array(
				'aid' => $this->aid,
                'bid' => bid,
				'uid' => $this->uid,
				'name' => $adata['name'],
				'dir' => date('Ym'),
				'url' => $adata['pngurl'],
				'type' => 'png',
				'width' => $width,
				'height' => $height,
				'createtime' => time(),
				'gid'=> '0'
			));

			return json(['status'=>1,'url'=>$url]);
		}
	}
	
	function sizecount($size){
		if($size >= 1073741824) {
			$size = round($size / 1073741824 * 100) / 100 . ' GB';
		} elseif($size >= 1048576) {
			$size = round($size / 1048576 * 100) / 100 . ' MB';
		} elseif($size >= 1024) {
			$size = round($size / 1024 * 100) / 100 . ' KB';
		} else {
			$size = $size . ' Bytes';
		}
		return $size;
	}

	public function ueditorconfig(){
		if(input('param.action') == 'config'){
			$config = [];
			$config['imageActionName'] = 'uploadimage';
			$config['imageFieldName'] = 'file';
			$config['imageUrlPrefix'] = '';
			return json($config);
		}elseif(input('param.action') == 'uploadimage'){
			return $this->index();
		}
	}

	//获取ffmpeg img
    public function ffmpeg_img(){
        if(false){}else{
        	return json(['status'=>1,'url'=>'']);
        }
    }
}
