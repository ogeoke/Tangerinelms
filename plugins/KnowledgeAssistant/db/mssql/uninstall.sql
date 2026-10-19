IF OBJECT_ID('knowledge_chat_feedback', 'U') IS NOT NULL DROP TABLE knowledge_chat_feedback;
IF OBJECT_ID('knowledge_chat_messages', 'U') IS NOT NULL DROP TABLE knowledge_chat_messages;
IF OBJECT_ID('knowledge_chat_conversations', 'U') IS NOT NULL DROP TABLE knowledge_chat_conversations;
IF OBJECT_ID('knowledge_chat_chunks', 'U') IS NOT NULL DROP TABLE knowledge_chat_chunks;
IF OBJECT_ID('knowledge_chat_rate_limits', 'U') IS NOT NULL DROP TABLE knowledge_chat_rate_limits;
IF OBJECT_ID('knowledge_chat_events', 'U') IS NOT NULL DROP TABLE knowledge_chat_events;
IF OBJECT_ID('knowledge_chat_unanswered', 'U') IS NOT NULL DROP TABLE knowledge_chat_unanswered;

IF OBJECT_ID('aicore_limit_notices', 'U') IS NOT NULL DROP TABLE aicore_limit_notices;
IF OBJECT_ID('aicore_tenant_limits', 'U') IS NOT NULL DROP TABLE aicore_tenant_limits;
IF OBJECT_ID('aicore_unanswered', 'U') IS NOT NULL DROP TABLE aicore_unanswered;
IF OBJECT_ID('aicore_usage', 'U') IS NOT NULL DROP TABLE aicore_usage;
IF OBJECT_ID('aicore_rate_limits', 'U') IS NOT NULL DROP TABLE aicore_rate_limits;
IF OBJECT_ID('aicore_embeddings', 'U') IS NOT NULL DROP TABLE aicore_embeddings;
IF OBJECT_ID('aicore_usage_month', 'U') IS NOT NULL DROP TABLE aicore_usage_month;
IF OBJECT_ID('aicore_user_day', 'U') IS NOT NULL DROP TABLE aicore_user_day;
