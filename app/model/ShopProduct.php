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

namespace app\model;
use think\facade\Db;
use think\facade\Log;
class ShopProduct
{
	//减关联库存
	public static function declinkstock($proid,$ggid,$num){
		$splitlist = Db::name('shop_ggsplit')->where('proid',$proid)->where("ggid1={$ggid} or ggid2={$ggid}")->select()->toArray();
		if(!$splitlist) return;
		$guige = Db::name('shop_guige')->where('id',$ggid)->find();
		foreach($splitlist as $k=>$v){
			if($v['ggid1'] == $ggid){
				$thisnum = $num * $v['multiple'];
				Db::name('shop_guige')->where('id',$v['ggid2'])->update(['stock'=>Db::raw("IF(stock>={$thisnum},stock-{$thisnum},0)"),'sales'=>Db::raw("sales+$thisnum")]);
			}
			if($v['ggid2'] == $ggid){
				//$thisnum = ceil($num / $v['multiple']);
				$thisStock = floor($guige['stock'] / $v['multiple']);
				$thisSales = floor($guige['sales'] / $v['multiple']);
				Db::name('shop_guige')->where('id',$v['ggid1'])->update(['stock'=>$thisStock,'sales'=>$thisSales]);
			}
		}
		self::calculateStock($proid);
	}
	//加关联库存
	public static function addlinkstock($proid,$ggid,$num){
		$splitlist = Db::name('shop_ggsplit')->where('proid',$proid)->where("ggid1={$ggid} or ggid2={$ggid}")->select()->toArray();
		if(!$splitlist) return;
		$guige = Db::name('shop_guige')->where('id',$ggid)->find();
		foreach($splitlist as $k=>$v){
			if($v['ggid1'] == $ggid){
				$thisnum = $num * $v['multiple'];
				Db::name('shop_guige')->where('id',$v['ggid2'])->update(['stock'=>Db::raw("stock+$thisnum"),'sales'=>Db::raw("sales-$thisnum")]);
			}
			if($v['ggid2'] == $ggid){
				$thisStock = floor($guige['stock'] / $v['multiple']);
				$thisSales = floor($guige['sales'] / $v['multiple']);
				Db::name('shop_guige')->where('id',$v['ggid1'])->update(['stock'=>$thisStock,'sales'=>$thisSales]);
			}
		}
		self::calculateStock($proid);
	}
	//计算商品总库存
	public static function calculateStock($proid){
		$ggids = Db::name('shop_ggsplit')->where('proid',$proid)->column('ggid1');
		if($ggids){
			$totalstock = Db::name('shop_guige')->where('proid',$proid)->where('id','not in',$ggids)->sum('stock');
			$totalsales = Db::name('shop_guige')->where('proid',$proid)->where('id','not in',$ggids)->sum('sales');
			Db::name('shop_product')->where('id',$proid)->update(['stock'=>$totalstock,'sales'=>$totalsales]);
		}
	}
	//验证关联库存
	public static function checkstock($prolist){
		$ggidnums = [];
		foreach($prolist as $v){
			$ggid = $v['guige']['id'];
			$linkggArr = Db::name('shop_ggsplit')->where('ggid1',$ggid)->select()->toArray();
			if($linkggArr){
				foreach($linkggArr as $linkgg){
					$ggid2 = $linkgg['ggid2'];
					$num = $v['num'] * $linkgg['multiple'];
					if($ggidnums[$ggid2]){
						$ggidnums[$ggid2] += $num;
					}else{
						$ggidnums[$ggid2] = $num;
					}
				}
			}else{
				if($ggidnums[$ggid]){
					$ggidnums[$ggid] += $v['num'];
				}else{
					$ggidnums[$ggid] = $v['num'];
				}
			}
		}
		foreach($ggidnums as $ggid=>$num){
			$guige = Db::name('shop_guige')->where('id',$ggid)->find();
			if($guige['stock'] < $num){
                $product_name = Db::name('shop_product')->where('aid',$guige['aid'])->where('id',$guige['proid'])->value('name');
                return ['status'=>0,'msg'=>$product_name . $guige['name'].'库存不足'];
            }
		}
		return ['status'=>1];
	}

	//加库存记录
	public static function addStockRecord($proid,$ggid,$stock){
		$product = Db::name('shop_product')->where('id',$proid)->find();
		if(!$product) return ['status'=>0,'msg'=>'商品不存在'];
		$guige = Db::name('shop_guige')->where('id',$ggid)->find();
		if(!$guige) return ['status'=>0,'msg'=>'规格不存在'];
		$data = [];
		$data['aid'] = $product['aid'];
		$data['bid'] = $product['bid'];
		$data['proid'] = $proid;
		$data['ggid'] = $ggid;
		$data['stock'] = $stock;
		$data['afterstock'] = $guige['stock'];
		$data['createtime'] = time();
		Db::name('shop_product_stockrecord')->insertGetId($data);
		return ['status'=>1];
	}

	/*验证会员等级限购*/
	public static function memberlevel_limit($aid,$mid,$product,$levelid){
		$levellimitdata = json_decode($product['levellimitdata'],true);
		$limitdata = [];
        $limitmsg = '';
		foreach($levellimitdata as $level){
			if($levelid == $level['level_id']){
                $startdays = 0;
			    if($level['days'] > 0){
                    $startdays = strtotime('-'.$level['days'].' day');
                }
			    if(getcustom('product_memberlevel_limit_month')){
                    if($level['days_type'] ==1){
                        $startdays = strtotime(date('Y-m-01'));
                    }else if($level['days_type'] ==2){
                        $member = Db::name('member')->where('id',$mid)->where('aid',$aid)->field('id,levelid,createtime')->find();
                        if($member){
                            //查询会员升级记录
                            $level_time = Db::name('member_levelup_order')->where('mid',$mid)->where('levelid',$member['levelid'])->where('status',2)->order('id desc')->value('levelup_time');
                            if(!$level_time || empty($level_time)){
                                $startdays = $member['createtime'];
                            }else{
                                $startdays = $level_time;
                            }
                        }
                    }
                }
			    if($startdays > 0){
                    $buynum =Db::name('shop_order_goods')->where('aid',$aid)->where('mid',$mid)->where('proid',$product['id'])->where('status','in','0,1,2,3')->where('createtime','between',[$startdays,time()])->sum('num');
                    $num = $product['num']??0;
                    if($buynum + $num>$level['limit_num']){
                        $limitdata['ismemberlevel_limit'] = true;
                        $limitdata['days'] = $level['days'];
                        $limitdata['limit_num'] = $level['limit_num'];

                        $limitmsg = '该商品'.$level['days'].'天内限购'.$level['limit_num'].'件';
                        if(getcustom('product_memberlevel_limit_month')){
                            $limitdata['days_type'] =  $level['days_type'];
                            if($level['days_type'] ==1){
                                $limitmsg = '本月购买额度已用完，请次月购买。';
                            }else if($level['days_type'] ==2){
                                $limitmsg = '当前'.t('会员',$aid).'等级购买额度已用完，请变更等级或购买其他产品。';
                            }
                        } 
                    }else{
                        $limitdata['ismemberlevel_limit'] = false;
                    } 
                }
			}
		}
        if($limitmsg) $limitdata['limitmsg'] = $limitmsg;
		return ['status'=>1,'limitdata'=>$limitdata];
	}

    public static function productlimitbuy($aid,$mid,$product,$buynum=1){
        if(getcustom('yx_productlimitbuy')){
            //验证营销商品限购活动
            $nowdaytime = strtotime(date("Y-m-d"));
            $activitys = Db::name('productlimitbuy_activity')->where('aid',$aid)->where('bid',$product['bid'])->where('status',1)->where('starttime','<=',$nowdaytime)->where('endtime','>=',$nowdaytime)->whereRaw(Db::raw('find_in_set('.$product['id'].',productids)'))->order('timetype asc,usertype asc,id asc')->select()->toArray();
            $limitdata = ['ismemberlevel_limit'=>false,'limitmsg'=>''];
            foreach($activitys as $av){
                if($product['limitdata']['ismemberlevel_limit']) break;

                //若天数或件数设置小于等于0，则用户无法购买活动商品
                if($av['num']<=0){
                    $limitdata['ismemberlevel_limit'] = true;
                    $limitdata['days'] = $limitdata['limit_num'] = 0;
                    $limitdata['limitmsg'] = '该商品暂时无法购买';
                    break;
                }
                //X天限购Y件
                if($av['timetype'] == 2){
                    if($av['day']<=0){
                        $limitdata['ismemberlevel_limit'] = true;
                        $limitdata['days'] = $limitdata['limit_num'] = 0;
                        $limitdata['limitmsg'] = '该商品暂时无法购买';
                        break;
                    }else{
                        if($av['day'] == 1){
                            $starttime = $nowdaytime;
                        }else{
                            $day = $av['day']-1;
                            $starttime = strtotime('-'.$day.' day',$nowdaytime);
                        }
                    }
                //每月限购
                }else if($av['timetype'] == 1){
                    $starttime = strtotime(date("Y-m"));
                //每日限购
                }else{
                    $starttime = $nowdaytime;
                }

                $where = [];
                $productids = explode(',',$av['productids']);
                $where[] = ['proid','in',$productids];

                //0 每人限购、1 所有人限购
                if($av['usertype'] == 0){
                    $where[] = ['mid','=',$mid];
                }
                $where[] = ['status','in','0,1,2,3'];
                $where[] = ['createtime','>=',$starttime];
                $where[] = ['createtime','<=',time()];
                //$where[] = ['gtype','=',0];//赠送的
                $where[] = ['aid','=',$aid];
                $ordergoodsnum = Db::name('shop_order_goods')->where($where)->sum('num');

                $allbuynum = $ordergoodsnum + $buynum;
                if($allbuynum > $av['num']){
                    $canbuynum = $av['num'] - $ordergoodsnum;
                    $limitdata['ismemberlevel_limit'] = true;
                    //X天限购Y件
                    if($av['timetype'] == 2){
                        $limitdata['days'] = $av['day'];
                        $limitdata['limit_num'] = $av['num'];
                        if($canbuynum>0){
                            $limitdata['limitmsg'] = $product['name'].'商品下单数量超出今日可购买配额，请减少下单数量或次日再来购买';
                        }else{
                            $limitdata['limitmsg'] = $product['name'].'商品购买配额已用完，请次日再来购买。';
                        }
                    //每月限购
                    }else if($av['timetype'] == 1){
                        $limitdata['days'] = date('t');
                        $limitdata['limit_num'] = $av['num'];
                        if($canbuynum>0){
                            $limitdata['limitmsg'] = $product['name'].'商品下单数量超出本月可购买配额，请减少下单数量或次月再来购买';
                        }else{
                            $limitdata['limitmsg'] = $product['name'].'商品本月购买配额已用完，请次月再来购买。';
                        }
                    //每日限购
                    }else{
                        $limitdata['days'] = 1;
                        $limitdata['limit_num'] = $av['num'];
                        if($canbuynum>0){
                            $limitdata['limitmsg'] = $product['name'].'商品下单数量超出今日可购买配额，请减少下单数量或次日再来购买';
                        }else{
                            $limitdata['limitmsg'] = $product['name'].'商品今日购买限额已用完，请次日再来购买。';
                        }
                    }
                    break;
                }
            }
            unset($av);
            return ['status'=>1,'limitdata'=>$limitdata];
        }
        
    }
	
	public static function getShopYingxiaoTag($product){
	     if(getcustom('shop_yingxiao_tag')){
	         //先查询有设置商品ID的  商品 > 分类 > 所有
             //设计页面过来时 proid,商品详情进来是id
             $proid = $product['proid']?$product['proid']:$product['id'];
             $aid =   $product['aid'];
             $bid =   $product['bid'];
             $cids =   $product['cid'];
             $where = [];
             $where[] = ['aid','=',$aid];
             $where[] = ['bid','=',$bid];
             $where[] = ['status','=',1];
             //商品
             $p_where[] = ['fwtype','=',2];
             $p_where[] = Db::raw("find_in_set(".$proid.",productids)");
             $p_where[] = ['productids','NOT NULL',null];
            $yingxiao_tag= Db::name('shop_yingxiao_tag')->where($where)->where($p_where)->order('sort desc')->find();
            //分类
            if(!$yingxiao_tag){
                if($cids){
                    $cids_arr = explode(',',$cids);
                    $c_where[] = ['fwtype','=',1];
                    $whereCid = [];
                    foreach($cids_arr as $k => $c2){
                        $whereCid[] = "find_in_set({$c2},categoryids)";
                    }
                    $c_where[] = Db::raw(implode(' or ',$whereCid));
                    $yingxiao_tag = Db::name('shop_yingxiao_tag')->where($where)->where($c_where)->order('sort desc')->find();
                }
              
                //所有的
                if(!$yingxiao_tag){
                    $yingxiao_tag = Db::name('shop_yingxiao_tag')->where($where)->where('fwtype',0)->order('sort desc')->find();
                }
            }
            if($yingxiao_tag){
                //替换销量变量
                $yingxiao_tag['sales_text'] = str_replace('[销量]',$product['sales'],$yingxiao_tag['sales_text']);
            }
            return    $yingxiao_tag;
         }
    }

    public static function saveOrderProductFormdata($aid,$formid,$formdata){
        if(getcustom('shop_product_form')){
            $form = Db::name('form')->where('aid',$aid)->where('id',$formid)->find();
            $data =[];
            $data['aid'] = $aid;
            $data['bid'] = $form['bid'];
            $data['formid'] = $form['id'];
            $data['title'] = $form['name'];
            $data['mid'] = mid;
            $data['status'] = 1;
            $data['createtime'] = time();
            $formcontent = json_decode($form['content'],true);
            foreach($formcontent as $k=>$v){
                $value = $formdata['form'.$k];
                if(is_array($value)){
                    $value = implode(',',$value);
                }
                $data['form'.$k] =   strval($value);
            }
            $price = 0;
            $ordernum = date('ymdHis').aid.rand(1000,9999);
            $data['money'] = $price;
            $data['ordernum'] = $ordernum;
            $orderid = Db::name('form_order')->insertGetId($data);
            return ['status'=>1,'orderid' => $orderid];
        }
    }
    //根据表单字段 生成商品证书
    // $form_id 表单id        $isedit 是否是编辑重新生成，编辑的不生成编号
    public static function createProductCertificateByForm($aid,$bid,$oglist=[],$isedit=0){
	    if(getcustom('shop_product_certificate')){
	        if(!$oglist) return [];
            foreach ($oglist as $ok=>$og){
                $form_id = Db::name('shop_product')->where('aid',$aid)->where('bid',$bid)->where('id',$og['proid'])->value('form_id');
                if(!$form_id)continue;
                $form = Db::name('form')->where('aid',$aid)->where('bid',$bid)->where('id',$form_id)->find();

                //没有表单或者表单没有关联证书，返回空
                if(!$form || !$form['certificate_poster_id']) continue;
                
                $form_order = Db::name('form_order')->where('aid',$aid)->where('bid',$bid)->where('id',$og['form_orderid'])->find();

                //没有填写表单，无数据，无法生成证书
                if(!$form_order) continue;
                
                $certificate = Db::name('certificate_poster')->where('aid',$aid)->where('id',$form['certificate_poster_id'])->find();
                //无证书，也无法生成
                if(!$certificate) continue;
                
                $formcontent = json_decode( $form['content'],true);
                $textReplaceArr =[];
                $certificate_no='';
                foreach($formcontent as $k=>$v){
                   $textkey = '['.$v['val1'].']';//姓名
                   $value = $form_order['form'.$k];
                    $textReplaceArr[$textkey] = $value;
               }
                //一个数量一个证书记录
               for($index=1;$index <= $og['num'];$index++) {
                   //证书记录
                   $certificate_poster_record = Db::name('certificate_poster_record')->where('aid',$aid)->where('hid',$certificate['id'])->where('ogid',$og['id'])->where('ogindex',$index)->find();
                   set_time_limit(0);
                   @ini_set('memory_limit', -1);
                   $poster_data = json_decode($certificate['poster_data'], true);
                   $poster_bg = $certificate['poster_bg'];
                   if (strpos($poster_bg, 'http') === false) {
                       $poster_bg = PRE_URL . $poster_bg;
                   }
                   $bg = imagecreatefromstring(request_get($poster_bg));
                   if ($bg) {
                       $bgwidth = imagesx($bg);
                       $bgheight = imagesy($bg);
                       if ($bgheight / $bgwidth > 1.92) $bgheight = floor($bgwidth * 1.92);
                       $target = imagecreatetruecolor($bgwidth, $bgheight);
                       imagecopy($target, $bg, 0, 0, 0, 0, $bgwidth, $bgheight);
                       imagedestroy($bg);
                   } else {
                       $bgwidth = 680;
                       $bgheight = 400;
                       $target = imagecreatetruecolor($bgwidth, $bgheight);
                       imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
                   }
                   $huansuan = $bgwidth / 600;
                   //$bgwidth = imagesx($bg);
                   //$bgheight = imagesy($bg);

                   $font = ROOT_PATH . "static/fonts/msyh.ttf";
                   foreach ($poster_data as $d) {
                       $d['left'] = intval(str_replace('px', '', $d['left'])) * $huansuan;
                       $d['top'] = intval(str_replace('px', '', $d['top'])) * $huansuan;
                       $d['width'] = intval(str_replace('px', '', $d['width'])) * $huansuan;
                       $d['height'] = intval(str_replace('px', '', $d['height'])) * $huansuan;
                       $d['size'] = intval(str_replace('px', '', $d['size'])) * $huansuan / 2 * 1.5;
                       if ($d['type'] == 'img') {
                           if ($textReplaceArr['[个人照片]']) {
                               $d['src'] = $textReplaceArr['[个人照片]'];
                           }
                           if ($d['src'][0] == '/') $d['src'] = PRE_URL . $d['src'];
                           $img = imagecreatefromstring(request_get($d['src']));
                           if ($img)
                               imagecopyresampled($target, $img, $d['left'], $d['top'], 0, 0, $d['width'], $d['height'], imagesx($img), imagesy($img));
                       } else if ($d['type'] == 'text') {
                           $d['content'] = str_replace(array_keys($textReplaceArr), array_values($textReplaceArr), $d['content']);
                           if ($d['content'] == '[下单时间]') {
                               //生成编号
                               $d['content'] = date('Y-m-d', $og['createtime']);
                           }
                           if ($d['content'] == '[证书编号]') {
                               //生成编号
                               if ($isedit == 1) {
                                   $certificate_no = $certificate_poster_record['certificate_no'];
                               } else {
                                   $certificate_poster_record_num = Db::name('certificate_poster_record')->where('aid', $aid)->where('hid', $certificate['id'])->count();
                                   $certificate_number_start = $certificate['certificate_number_start'] + $certificate_poster_record_num + 1;
                                   $certificate_no = $certificate['certificate_number_prefix'] . $certificate_number_start;
                               }

                               $d['content'] = $certificate_no;
                           }
                           $colors = hex2rgb($d['color']);
                           $color = imagecolorallocate($target, $colors['red'], $colors['green'], $colors['blue']);

                           imagettftext($target, $d['size'], 0, $d['left'], $d['top'] + $d['size'], $color, $font, $d['content']);
                           //imagettftext($target, $d['size']+1, 0, $d['left'], $d['top'] + $d['size'], $color, $font,  $d['content']);
                           // 绘制描边
                       } else if ($d['type'] == 'textarea') {
                           $d['content'] = str_replace(array_keys($textReplaceArr), array_values($textReplaceArr), $d['content']);
                           $colors = hex2rgb($d['color']);
                           $color = imagecolorallocate($target, $colors['red'], $colors['green'], $colors['blue']);
                           $string = $d['content'];
                           $_string = '';
                           $__string = '';
                           $_height = 0;
                           mb_internal_encoding("UTF-8"); // 设置编码
                           for ($i = 0; $i < mb_strlen($string); $i++) {
                               $box = imagettfbbox($d['size'], 0, $font, $_string);
                               $_string_length = $box[2] - $box[0];
                               $box = imagettfbbox($d['size'], 0, $font, mb_substr($string, $i, 1));
                               if ($_string_length + $box[2] - $box[0] < $d['width'] * 1) {
                                   $_string .= mb_substr($string, $i, 1);
                               } else {
                                   $_height += $box[1] - $box[7] + 4;
                                   //var_dump($_height.'--'.$d['height']);
                                   if ($_height >= $d['height'] * 1) {
                                       break;
                                   }
                                   $__string .= $_string . "\n";
                                   $_string = mb_substr($string, $i, 1);
                               }
                           }
                           $__string .= $_string;
                           $box = imagettfbbox($d['size'], 0, $font, mb_substr($__string, 0, 1));
                           imagettftext($target, $d['size'], 0, $d['left'], $d['top'] + ($box[3] - $box[7]), $color, $font, $__string);

                       } else if ($d['type'] == 'shadow') {
                           $rgba = explode(',', str_replace(array(' ', '(', ')', 'rgba'), '', $d['shadow']));
                           //dump($rgba);
                           $black = imagecreatetruecolor($d['width'], $d['height']);
                           imagealphablending($black, false);
                           imagesavealpha($black, true);
                           $blackcolor = imagecolorallocatealpha($black, $rgba[0], $rgba[1], $rgba[2], (1 - $rgba[3]) * 127);
                           imagefill($black, 0, 0, $blackcolor);
                           imagecopy($target, $black, $d['left'], $d['top'], 0, 0, $d['width'], $d['height']);
                           imagedestroy($black);
                       }
                   }
                   $url = "/upload/{$aid}/" . date('Ym/d_His') . rand(1000, 9999) . '.jpg';
                   $filepath = ROOT_PATH . ltrim($url, '/');
                   mk_dir(dirname($filepath));
                   imagejpeg($target, $filepath, 100);
                   $poster_url = PRE_URL . $url;
                
                   if (!$certificate_poster_record) {
                       //增加post记录
                       $indata = [];
                       $indata['aid'] = $aid;
                       $indata['hid'] = $form['certificate_poster_id'];
                       $indata['certificate_no'] = $certificate_no;
                       $indata['start_time'] = 0;
                       $indata['posterurl'] = $poster_url;
                       $indata['ogid'] = $og['id'];
                       $indata['createtime'] = time();
                       $indata['huomacode'] = $og['huomacode'] ?? '';
                       $indata['mid'] = $og['mid'] ?? 0;
                       $indata['ogindex'] = $index;
                       $poster_id = Db::name('certificate_poster_record')->insertGetId($indata);
                   } else {

                       Db::name('certificate_poster_record')->where('id', $certificate_poster_record['id'])->update(['posterurl' => $poster_url]);
                       $poster_id = $certificate_poster_record['id'];
                   }
               }
//               Db::name('shop_order_goods')->where('aid',$aid)->where('bid',$bid)->where('id',$og['id'])->update(['certificate_poster_record_id' => $poster_id]);//存的最后一个，因和数量挂钩，已弃用
           }
        }
    }

    public static function product_presell($product,$shoppresell,$businesspresell=-1){
        if(getcustom('product_presell')){
            $product['presellAuth'] = 0;//商品预售权限
            $presell_earnest_money = 0;//定金
            $product['presell_swell_money'] = 0;//膨胀抵扣金额
            $product['presellmsg'] = '';//定金+膨胀信息

            if($product['presell']){
                //查询商品预售平台权限
                $presellAuth = true;
                $admin_user = Db::name('admin_user')->where('aid',$product['aid'])->where('bid',0)->where('isadmin','>=',1)->where('isadmin','<=',2)->field('auth_type,auth_data')->find();
                if(!$admin_user){
                   $presellAuth = false; 
               }else if($admin_user['auth_type'] !=1){
                    $admin_auth = !empty($admin_user['auth_data'])?json_decode($admin_user['auth_data'],true):[];
                    if(!in_array('ProductPresellAuth,ProductPresellAuth',$admin_auth)) $presellAuth = false;
                }
                //查询商品预售商家权限
                if($presellAuth && $product['bid'] != 0){
                    $admin_user2 = Db::name('admin_user')->where('aid',$product['aid'])->where('bid',$product['bid'])->where('isadmin',1)->field('auth_type,auth_data')->find();
                    if(!$admin_user2){
                        $presellAuth = false;
                    }else if($admin_user2['auth_type'] !=1){
                        $admin_auth2 = !empty($admin_user2['auth_data'])?json_decode($admin_user2['auth_data'],true):[];
                        if(!in_array('ProductPresellAuth,ProductPresellAuth',$admin_auth2)) $presellAuth = false;
                    }
                }

                if($presellAuth){
                    if($product['bid']!=0){
                        if(!isset($businesspresell) || $businesspresell == -1){
                            $product['presellAuth'] = Db::name('business')->where('id',$product['bid'])->value('presell');
                        }else{
                            $product['presellAuth'] = $businesspresell;
                        }
                    }else{
                        $product['presellAuth'] = $shoppresell;
                    }
                    if($product['presellAuth'] && $product['presell_start_time']<=time() && (time()<= $product['presell_end_time'] || time()<= $product['presell_payday2']) ){
                        $product['balance'] = 0;//尾款参数失效
                        //开启商品预售、且定金金额大0、且在活动时间范围内
                        if($product['presell_earnest_money']>0){
                            $product['nocanaddcart'] = true;
                            $presell_earnest_money = $product['presell_earnest_money'];
                            $product['presellmsg'] .= '支付'.formatMoney($presell_earnest_money).'元';//定金+膨胀信息
                            //开启定金膨胀、且膨胀倍数大于0
                            if($product['presell_swell'] && $product['presell_swell_num']>0){
                                $product['presell_swell_money'] = $product['presell_earnest_money']*$product['presell_swell_num'];
                                $presell_earnest_allmoney = $product['presell_earnest_money'] + $product['presell_swell_money'];
                                $product['presellmsg'] .= '，膨胀'.$product['presell_swell_num'].'倍可抵扣'.formatMoney($product['presell_swell_money']).'元';//定金+膨胀信息
                            }
                            $product['buybtn_name']  = '定金：￥'.floatval($product['presell_earnest_money']);//重置立即购买名称
                        }
                    }
                }
            }
            $product['presell_earnest_money'] = $presell_earnest_money;//定金为0
            return $product;
        }
    }

    //记录产品变动记录
    public static function recordProductLog($aid, $bid,$new_product,$old_guiges,$new_guiges,$uid){
        if(getcustom('shop_product_log',$aid)){
            foreach($new_guiges as $ks=>$guige){
                $old_guige = $old_guiges[$ks]??[];
                $data = [];
                $data['aid'] = $aid;
                $data['bid'] = $bid;
                $data['proid'] = $guige['proid']??0;
                $data['product_name'] = $new_product['name']??'';
                $data['old_guige_name'] = $old_guige['name']??'';
                $data['new_guige_name'] = $guige['name']??'';
                $data['ks'] = $ks;
                $data['old_price'] = $old_guige['sell_price']??0;
                $data['old_stock'] = $old_guige['stock']??0;
                $data['new_price'] = $guige['sell_price']??0;
                $data['new_stock'] = $guige['stock']??0;

                $data['uid'] = $uid;
                $data['type'] = $old_guige?1:0;//0新增 1修改 2删除
                $data['createtime'] = time();
                Db::name('shop_product_log')->insert($data);
                unset($old_guiges[$ks]);
            }
            //剩下的旧规格代表已经删除掉了
            foreach($old_guiges as $old_ks=>$old_guige){
                $data = [];
                $data['aid'] = $aid;
                $data['bid'] = $bid;
                $data['proid'] = $old_guige['proid']??0;
                $data['product_name'] = $new_product['name']??'';
                $data['old_guige_name'] = $old_guige['name']??'';
                $data['new_guige_name'] = '';
                $data['ks'] = $old_ks;
                $data['old_price'] = $old_guige['sell_price']??0;
                $data['old_stock'] = $old_guige['stock']??0;
                $data['new_price'] = 0;
                $data['new_stock'] = 0;
                $data['uid'] = $uid;
                $data['type'] = 2;//0新增 1修改 2删除
                $data['createtime'] = time();
                Db::name('shop_product_log')->insert($data);
            }
            return ['status'=>1,'msg'=>'产品变动记录成功'];
        }
    }

    //格式化时间戳为天数
    public static function getreachDays($product_reach_days){
        if(getcustom('gufeng_waimao_custom')){
            $now_time = time();
            if($product_reach_days<$now_time){
                return 0;
            }
            $dif_time = $product_reach_days-$now_time;
            return floor($dif_time/86400);
        }
    }

    //商户撤销商品审核
    public static function cancelAudit($aid,$bid,$id){
        try {

            $product_audit = Db::name('shop_product_audit')->where('aid',$aid)->where('id', $id)->where('bid',$bid)->value('id');
            if ($product_audit) {
                Db::name('shop_product_audit')->where('id',$id)->where('aid',$aid)->where('bid',$bid)->update(['ischecked'=>3,'check_reason'=>'商户撤销审核']);
            }
            Db::name('shop_product')->where('id',$id)->where('aid',$aid)->where('bid',$bid)->update(['ischecked'=>3,'check_reason'=>'商户撤销审核']);

            return ['status'=>1,'msg'=>'操作成功'];
        }catch (\Exception $e) {

            return ['status'=>0,'msg'=>$e->getMessage()];
        }
    }
}