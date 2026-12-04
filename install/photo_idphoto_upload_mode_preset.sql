-- 证件照 C 端使用逻辑优化：模板级上传要求预置（幂等，可重复执行）
-- 逻辑：选择模板 → 按模板要求上传（结婚登记=男女两张；其余证件照=摄像头实拍）→ 付款交付
-- 机制：photo_template.params_map 新增 upload_mode 键（camera=实拍 / 缺省=相册上传），
--       结婚登记模板 photo_count=2 + photo_slots=["photo","photo2"]（生成链路多图契约已就绪）
SET @aid = 1;

-- 1) 结婚登记模板：双人像上传（男、女各一张参考图）
UPDATE `ddwx_photo_template`
SET `photo_count` = 2,
    `params_map`  = JSON_SET(
        IF(JSON_VALID(`params_map`), `params_map`, '{}'),
        '$.photo_slots', JSON_ARRAY('photo', 'photo2')
    )
WHERE `aid` = @aid AND `id` = 690;

-- 2) 其余证件照模板：要求摄像头实拍（身份证照类场景；结婚登记除外）
UPDATE `ddwx_photo_template`
SET `params_map` = JSON_SET(
        IF(JSON_VALID(`params_map`), `params_map`, '{}'),
        '$.upload_mode', 'camera'
    )
WHERE `aid` = @aid AND `category` = 'idphoto' AND `id` <> 690;

-- 验证
SELECT `id`, `name`, `photo_count`,
       JSON_UNQUOTE(JSON_EXTRACT(`params_map`, '$.upload_mode'))   AS upload_mode,
       JSON_UNQUOTE(JSON_EXTRACT(`params_map`, '$.photo_slots'))   AS photo_slots
FROM `ddwx_photo_template`
WHERE `aid` = @aid AND `category` = 'idphoto' AND `id` IN (690, 7, 659)
ORDER BY `id`;
