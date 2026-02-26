-- Uninstall

IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_ai_faqs_status')
BEGIN
    ALTER TABLE ai_faqs DROP CONSTRAINT CK_ai_faqs_status
END;

IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_ai_faq_index_status')
BEGIN
    ALTER TABLE ai_faqs DROP CONSTRAINT CK_ai_faq_index_status
END;

IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_chunks_source')
BEGIN
    DROP INDEX IX_ai_chunks_source ON ai_chunks
END;

IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_messages_conversation_id')
BEGIN
    DROP INDEX IX_ai_messages_conversation_id ON ai_messages
END;

IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_faqs_status')
BEGIN
    DROP INDEX IX_ai_faqs_status ON ai_faqs
END;

IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_faq_index_status')
BEGIN
    DROP INDEX IX_ai_faq_index_status ON ai_faqs
END;

IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_conversations_user_id')
BEGIN
    DROP INDEX IX_ai_conversations_user_id ON ai_faqs
END;

IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_conversations_deleted_at')
BEGIN
    DROP INDEX IX_ai_conversations_deleted_at ON ai_faqs
END;


IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_messages')
BEGIN
    DROP TABLE ai_messages
END;

IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_conversations')
BEGIN
    DROP TABLE ai_conversations
END;

IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_chunks')
BEGIN
    DROP TABLE ai_chunks
END;

IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_query_logs')
BEGIN
    DROP TABLE ai_query_logs
END;

IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_documents')
BEGIN
    DROP TABLE ai_documents
END;

IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_faqs')
BEGIN
    DROP TABLE ai_faqs
END;

