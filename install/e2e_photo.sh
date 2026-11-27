#!/bin/bash
# P1 中台 photo 模块 e2e 验证（fail-closed 断言门禁）
# 链路：插测试订单 → HTTP 调 ApiPhotoWebhook/execute（HMAC 签名）→ 查库断言状态机/成品落盘
# 凭据注入：DBPASS 环境变量（不入库不落盘）
set -e
cd /home/www/eivie.cn
PHP=/www/server/php/74/bin/php
: "${DBPASS:?need DBPASS env var}"
MYSQL="mysql -u eivie_cn -p$DBPASS eivie_cn -N"
SECRET=$($MYSQL -e "SELECT webhook_secret FROM ddwx_photo_set WHERE aid=1")

echo "=== [0] 前置：测试人像 + 会员 + session ==="
# 测试人像（部署流程已预传 upload/1/photo_test/test_portrait.png）
mkdir -p upload/1/photo_test
ls -la upload/1/photo_test/
SRC="upload/1/photo_test/test_portrait.png"
[ -f "$SRC" ] || { echo "FAIL: 测试人像不存在（需预传）"; exit 1; }

# 测试会员 + session（若不存在则建）
MID=$($MYSQL -e "SELECT id FROM ddwx_member WHERE aid=1 LIMIT 1")
if [ -z "$MID" ]; then
  MID=$($MYSQL -e "INSERT INTO ddwx_member (aid,nickname,createtime) VALUES (1,'photo_e2e测试',UNIX_TIMESTAMP()); SELECT LAST_INSERT_ID();")
fi
echo "test mid=$MID"
$MYSQL -e "DELETE FROM ddwx_session WHERE session_id='photo_e2e_session'; INSERT INTO ddwx_session (session_id,aid,mid,user_agent,login_time,login_ip,platform) VALUES ('photo_e2e_session',1,$MID,'e2e',UNIX_TIMESTAMP(),'127.0.0.1','h5');"

echo "=== [1] 模板列表接口（C端,带session） ==="
R1=$(curl -sk -X POST "https://127.0.0.1/index.php?s=/ApiPhoto/templates&aid=1&session_id=photo_e2e_session" -H 'Host: eivie.cn' -d 'page=1')
echo "$R1" | head -c 500; echo
echo "$R1" | grep -q '"status":1' && echo "PASS: templates status=1" || { echo "FAIL: templates"; exit 1; }
CNT=$(echo "$R1" | grep -o '"name"' | wc -l)
[ "$CNT" -ge 4 ] && echo "PASS: templates >=4" || { echo "FAIL: templates count=$CNT"; exit 1; }

echo "=== [2] 创建订单（免费模板临时用 0 元测试模板 id=1 改价? 用现有 9.9 模板 → 应返回 payorderid） ==="
R2=$(curl -sk -X POST "https://127.0.0.1/index.php?s=/ApiPhoto/createOrder&aid=1&session_id=photo_e2e_session" -H 'Host: eivie.cn' -d "template_id=1&photo=/upload/1/photo_test/test_portrait.png")
echo "$R2" | head -c 400; echo
echo "$R2" | grep -q '"payorderid"' && echo "PASS: createOrder 付费返回 payorderid" || { echo "FAIL: createOrder"; exit 1; }
ORDER_ID=$(echo "$R2" | grep -oE '"orderid":"?[0-9]+' | grep -oE '[0-9]+')
PAYORDER_ID=$(echo "$R2" | grep -oE '"payorderid":"?[0-9]+' | grep -oE '[0-9]+')
echo "order_id=$ORDER_ID payorder_id=$PAYORDER_ID"

echo "=== [3] 模拟支付成功（payorder status=1）+ paynotify 旁路确认 ==="
$MYSQL -e "UPDATE ddwx_payorder SET status=1,paytime=UNIX_TIMESTAMP(),paytype='测试支付',paytypeid=1 WHERE id=$PAYORDER_ID;"
R3=$(curl -sk -X POST "https://127.0.0.1/index.php?s=/ApiPhoto/paynotify&aid=1&session_id=photo_e2e_session" -H 'Host: eivie.cn' -d "orderid=$ORDER_ID")
echo "$R3"; echo
echo "$R3" | grep -q '"order_status":1' && echo "PASS: paynotify 推进 status=1" || { echo "FAIL: paynotify"; exit 1; }
ST=$($MYSQL -e "SELECT status FROM ddwx_photo_order WHERE id=$ORDER_ID")
[ "$ST" == "1" ] && echo "PASS: DB status=1(已支付待生成)" || { echo "FAIL: DB status=$ST"; exit 1; }

echo "=== [4] 签名验证（错误签名应拒绝） ==="
TS=$(date +%s)
BAD=$(curl -sk -X POST "https://127.0.0.1/index.php?s=/ApiPhotoWebhook/execute" -H 'Host: eivie.cn' -d "aid=1&order_id=$ORDER_ID&ts=$TS&sign=badbadbad")
echo "bad sign resp: [$BAD]"
echo "$BAD" | grep -q 'sign error' && echo "PASS: 错误签名被拒" || { echo "FAIL: 签名未拦截"; exit 1; }

echo "=== [5] 正式执行（异步触发已在 paynotify 自动发生；此处轮询等待异步完成） ==="
SIGN=$(echo -n "1|$ORDER_ID|$TS" | openssl dgst -sha256 -hmac "$SECRET" | awk '{print $NF}')
# 轮询等待异步生成完成（最多 150s）
WAIT=0
while [ $WAIT -lt 75 ]; do
  ST=$($MYSQL -e "SELECT status FROM ddwx_photo_order WHERE id=$ORDER_ID")
  if [ "$ST" == "3" ] || [ "$ST" == "4" ] || [ "$ST" == "5" ]; then break; fi
  sleep 2; WAIT=$((WAIT+1))
done
echo "waited $((WAIT*2))s, final pre-check status=$ST"

echo "=== [6] 断言状态机 + 成品落盘 ==="
ST=$($MYSQL -e "SELECT status FROM ddwx_photo_order WHERE id=$ORDER_ID")
OUT=$($MYSQL -e "SELECT output_image FROM ddwx_photo_order WHERE id=$ORDER_ID")
META=$($MYSQL -e "SELECT output_meta FROM ddwx_photo_order WHERE id=$ORDER_ID")
ERR=$($MYSQL -e "SELECT error_msg FROM ddwx_photo_order WHERE id=$ORDER_ID")
echo "status=$ST output=$OUT meta=$META err=$ERR"
[ "$ST" == "3" ] && echo "PASS: status=3 生成完成" || { echo "FAIL: status=$ST err=$ERR"; exit 1; }
[ -n "$OUT" ] || { echo "FAIL: 无成品路径"; exit 1; }
F="/home/www/eivie.cn/$OUT"
[ -f "$F" ] && echo "PASS: 成品文件存在 $(ls -la $F | awk '{print $5}') bytes" || { echo "FAIL: 成品文件不存在 $F"; exit 1; }
# 魔数断言 JPEG
HEX=$(head -c 2 "$F" | xxd -p)
[ "$HEX" == "ffd8" ] && echo "PASS: JPEG 魔数" || { echo "FAIL: 魔数=$HEX"; exit 1; }
echo "$META" | grep -q '295' && echo "$META" | grep -q '413' && echo "PASS: 295x413 规格" || { echo "WARN: 规格 meta=$META"; }
# 尺寸实测
SIZE=$($PHP -r '$i=getimagesize("'$F'"); echo $i[0]."x".$i[1];')
[ "$SIZE" == "295x413" ] && echo "PASS: 实测 $SIZE" || echo "WARN: 实测 $SIZE (期望 295x413)"

echo "=== [7] status/result C 端接口 ==="
R7=$(curl -sk -X POST "https://127.0.0.1/index.php?s=/ApiPhoto/status&aid=1&session_id=photo_e2e_session" -H 'Host: eivie.cn' -d "orderid=$ORDER_ID")
echo "$R7"; echo
echo "$R7" | grep -q '"order_status":3' && echo "PASS: status 接口=3" || { echo "FAIL: status 接口"; exit 1; }
R8=$(curl -sk -X POST "https://127.0.0.1/index.php?s=/ApiPhoto/result&aid=1&session_id=photo_e2e_session" -H 'Host: eivie.cn' -d "orderid=$ORDER_ID")
echo "$R8" | head -c 300; echo
echo "$R8" | grep -q '"url"' && echo "PASS: result 接口返回成品URL" || { echo "FAIL: result 接口"; exit 1; }

echo "=== [8] 幂等性：重复 execute 应跳过 ==="
R8b=$(curl -sk -m 30 -X POST "https://127.0.0.1/index.php?s=/ApiPhotoWebhook/execute" -H 'Host: eivie.cn' -d "aid=1&order_id=$ORDER_ID&ts=$TS&sign=$SIGN")
echo "repeat resp: [$R8b]"
echo "$R8b" | grep -q 'skip' && echo "PASS: 重复执行被互斥跳过" || { echo "FAIL: 幂等"; exit 1; }

echo ""
echo "====== ALL E2E PASS ======"
