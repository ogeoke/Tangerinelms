-- Uninstall
IF EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'FK_ai_chunks_documents')
BEGIN
    ALTER TABLE ai_chunks DROP CONSTRAINT FK_ai_chunks_documents
END;

IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_chunks_document_id')
BEGIN
    DROP INDEX IX_ai_chunks_document_id ON ai_chunks
END;

IF EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'FK_ai_messages_conversations')
BEGIN
    ALTER TABLE ai_messages DROP CONSTRAINT FK_ai_messages_conversations
END;

IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_messages_conversation_id')
BEGIN
    DROP INDEX IX_ai_messages_conversation_id ON ai_messages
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

IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_documents')
BEGIN
    DROP TABLE ai_documents
END;

IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_query_logs')
BEGIN
    DROP TABLE ai_query_logs
END;
