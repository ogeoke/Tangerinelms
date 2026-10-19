UPDATE core_setting SET param_value='openai-compatible' WHERE param_name='aicore_provider';
UPDATE core_setting SET param_value='http://127.0.0.1:18090/v1' WHERE param_name IN ('aicore_compatible_base_url','aicore_image_base_url');
UPDATE core_setting SET param_value='on' WHERE param_name='aicore_allow_private_endpoints';
UPDATE core_setting SET param_value='off' WHERE param_name='aicore_streaming';
UPDATE core_setting SET param_value='demo-model' WHERE param_name IN ('aicore_model','aicore_image_model');
UPDATE core_setting SET param_value='demo-not-a-real-key' WHERE param_name IN ('aicore_api_key','aicore_image_api_key');
UPDATE core_setting SET param_value='' WHERE param_name='url';
