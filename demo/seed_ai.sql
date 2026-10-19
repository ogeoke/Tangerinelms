UPDATE core_setting SET param_value='openai-compatible' WHERE param_name IN ('knowledgeassistant_provider','knowledgeassistant_key_provider');
UPDATE core_setting SET param_value='http://127.0.0.1:18090/v1' WHERE param_name IN ('knowledgeassistant_compatible_base_url','knowledgeassistant_image_base_url');
UPDATE core_setting SET param_value='on' WHERE param_name='knowledgeassistant_allow_private_endpoints';
UPDATE core_setting SET param_value='off' WHERE param_name='knowledgeassistant_streaming';
UPDATE core_setting SET param_value='demo-model' WHERE param_name IN ('knowledgeassistant_model','knowledgeassistant_image_model');
UPDATE core_setting SET param_value='demo-not-a-real-key' WHERE param_name IN ('knowledgeassistant_api_key','knowledgeassistant_image_api_key');
UPDATE core_setting SET param_value='30' WHERE param_name='knowledgeassistant_unanswered_days';
UPDATE core_setting SET param_value='' WHERE param_name='url';
