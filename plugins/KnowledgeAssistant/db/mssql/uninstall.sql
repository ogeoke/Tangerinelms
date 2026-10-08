IF OBJECT_ID('knowledge_chat_feedback', 'U') IS NOT NULL DROP TABLE knowledge_chat_feedback;
IF OBJECT_ID('knowledge_chat_messages', 'U') IS NOT NULL DROP TABLE knowledge_chat_messages;
IF OBJECT_ID('knowledge_chat_conversations', 'U') IS NOT NULL DROP TABLE knowledge_chat_conversations;
IF OBJECT_ID('knowledge_chat_chunks', 'U') IS NOT NULL DROP TABLE knowledge_chat_chunks;
IF OBJECT_ID('knowledge_chat_rate_limits', 'U') IS NOT NULL DROP TABLE knowledge_chat_rate_limits;
IF OBJECT_ID('knowledge_chat_events', 'U') IS NOT NULL DROP TABLE knowledge_chat_events;
IF OBJECT_ID('knowledge_chat_unanswered', 'U') IS NOT NULL DROP TABLE knowledge_chat_unanswered;

IF OBJECT_ID('knowledge_chat_embeddings', 'U') IS NOT NULL DROP TABLE knowledge_chat_embeddings;
