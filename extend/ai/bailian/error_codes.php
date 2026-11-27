<?php
// +----------------------------------------------------------------------
// | 阿里云百炼 API 错误码中文化映射表
// | 依据: 阿里百炼API文档/错误码.md 官方错误码文档整理
// | 匹配策略: 精确错误码匹配 → 消息关键词模糊匹配 → 兜底保留原文
// +----------------------------------------------------------------------

return [
    // ===== 鉴权 / 账户类 =====
    'InvalidApiKey'      => 'API Key 无效，请检查百炼控制台中的 API Key 配置是否正确（以 sk- 开头，勿混用其他服务商密钥）',
    'invalid_api_key'    => 'API Key 无效，请检查百炼控制台中的 API Key 配置是否正确（以 sk- 开头，勿混用其他服务商密钥）',
    'Arrearage'          => 'API Key 所属的阿里云账号欠费，访问被拒绝。请前往阿里云费用与成本页面充值后重试',
    'AccessDenied'       => '无权访问该模型。可能原因：模型需申请权限、或模型免费额度已耗尽且不支持付费使用',
    'access_denied'      => '无权访问该模型。可能原因：模型需申请权限、或模型免费额度已耗尽且不支持付费使用',
    'invalid access token or token expired' => 'API Key 无效或已过期，请检查 API Key 及对应 Base URL 是否正确',

    // ===== 模型类 =====
    'ModelNotFound'      => '模型不存在。请检查模型名称是否正确，或在百炼模型广场确认该模型已开通',
    'model_not_found'    => '模型不存在。请检查模型名称是否正确，或在百炼模型广场确认该模型已开通',
    'The product is not activated' => '模型服务未开通，请在百炼控制台模型广场开通该模型后重试',
    'Model.AccessDenied' => '无权限调用该模型，请在百炼控制台确认模型调用权限',

    // ===== 参数类 =====
    'InvalidParameter'   => '请求参数不合法，请检查请求参数是否完整且格式正确',
    'invalid_request_error' => '请求参数不合法，请检查请求参数格式',
    'You must provide a model parameter' => '请求缺少 model 参数',
    'does not exist or you do not have access' => '模型不存在或无权访问，请检查模型名称是否正确，或在百炼模型广场确认该模型已开通',
    'does not exist' => '模型不存在，请检查模型名称是否正确，或在百炼模型广场确认该模型已开通',
    'Input data may contain inappropriate content' => '输入内容包含敏感或违规信息，已被内容安全拦截，请修改内容后重试',
    'Output data may contain inappropriate content' => '生成内容包含敏感或违规信息，请修改提示词后重试',

    // ===== 限流 / 配额类 =====
    'Throttling'         => '请求过于频繁触发限流，请降低调用频率或稍后重试',
    'Requests throttling triggered' => '请求过于频繁触发限流，请降低调用频率或稍后重试',
    'Too many requests'  => '请求过多触发限流，请稍后重试',
    'FlowNotPublished'   => '应用流程未发布，请先在百炼控制台发布应用流程后重试',

    // ===== 图片尺寸/文件类 =====
    'InvalidURL'         => '传入的图片/文件 URL 无效或无法访问，请检查 URL 是否正确',
    'download image failed' => '图片下载失败，请检查图片 URL 是否可正常访问',
    'read image error'   => '图片读取失败，请检查图片文件是否损坏或格式是否正确',
    'image format error' => '图片格式错误，请使用 JPG/JPEG/PNG/BMP/WEBP 格式的图片',
    'Invalid image format or corrupted file' => '图片格式错误或文件损坏，请检查图片文件是否完整',
    'The image content does not comply with green network verification' => '图片内容不合规，请更换符合内容安全规范的图片',
    'InvalidImageResolution' => '图片分辨率不符合要求，分辨率需在 256×256 至 5760×3240 像素之间',
    'InvalidImageFormat'  => '图片格式不符合要求，请使用 JPEG、PNG、JPG、BMP、WEBP 格式的图片',
    'The size of image is beyond limit' => '图片大小超出限制，要求图片长宽比例不大于2且最长边不大于4096',
    'the size of input image is too small or too large' => '图片尺寸过小或过大，请调整图片尺寸以符合 API 要求',
    'The image length and width do not meet the model restrictions' => '图片尺寸不符合模型要求，宽高均不小于10像素且宽高比不超过200:1',
    'Failed to decode the image' => '图片解码失败，请确认图片文件未损坏且格式符合要求',
    'The image size is not supported for the data inspection' => '图片尺寸不受支持，请调整图片尺寸后重试',

    // ===== 视频类 =====
    'The video modality input does not meet the requirements' => '视频输入不符合要求，请检查视频时长、分辨率或图像数量',
    'Invalid video file' => '视频文件无效，请检查视频文件是否损坏或格式是否正确',
    'read video error'   => '视频读取失败，请检查视频文件是否损坏或格式是否受支持',
    'Invalid video resolution' => '视频分辨率不符合要求，请调整视频分辨率后重试',
    'Invalid video FPS'  => '视频帧率不符合要求，视频帧率需在 15-60fps 之间',
    'Invalid file duration' => '视频/音频时长不符合要求，请调整后重试',

    // ===== 文件通用类 =====
    'File format unsupported' => '文件格式不受支持，请使用支持的文件格式',
    'File too large'     => '文件大小超出限制，请压缩后重试',
    'The file format is illegal and cannot be opened' => '文件格式不合法或无法打开，请确认文件未损坏且格式正确',

    // ===== 内容审核类 =====
    'IPInfringementSuspect' => '输入内容涉嫌知识产权侵权，请检查内容后重试',
    'CustomRoleBlocked'  => '输入或输出内容未通过自定义内容策略，请调整内容或策略',

    // ===== 服务端错误 =====
    'InternalError'      => '阿里云服务内部错误，请稍后重试',
    'internal_error'     => '阿里云服务内部错误，请稍后重试',
    'SystemError'        => '阿里云服务系统错误，请稍后重试',
    'ModelServingError'  => '模型服务暂不可用，网络资源饱和，请稍后重试',
    'ModelUnavailable'   => '模型暂时无法提供服务，请稍后重试',
    'RequestTimeOut'     => '请求超时，请稍后重试或降低请求复杂度',
    'RequestTimedOut'    => '请求超时，请稍后重试或降低请求复杂度',
    'APIConnectionError' => '网络连接失败，可能是本地网络或代理问题，请检查网络后重试',
    'Bad gateway'        => '网关异常，请稍后重试',
    'ServiceUnavailable' => '服务暂不可用，请稍后重试',
];
