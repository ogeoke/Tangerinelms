-- Install

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_documents')
BEGIN
    CREATE TABLE ai_documents (
          id INT IDENTITY(1,1) PRIMARY KEY,
          title NVARCHAR(255) NOT NULL,
          file_path NVARCHAR(MAX) NULL,
          type NVARCHAR(50) NULL,
          course_id INT NULL,
          visibility_role NVARCHAR(100) NULL,
          status NVARCHAR(50) NOT NULL DEFAULT 'pending',
          created_at DATETIME2 NOT NULL DEFAULT GETDATE()
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_chunks')
BEGIN
    CREATE TABLE ai_chunks (
       id INT IDENTITY(1,1) PRIMARY KEY,
       source_type NVARCHAR(50) NOT NULL,
       source_id INT NOT NULL,
       content NVARCHAR(MAX) NOT NULL,
       embedding NVARCHAR(MAX) NOT NULL,
       metadata NVARCHAR(MAX) NULL,
       created_at DATETIME2 NOT NULL DEFAULT GETDATE()
    )
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_chunks_source')
BEGIN
    CREATE INDEX IX_ai_chunks_source ON ai_chunks(source_type, source_id)
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_query_logs')
BEGIN
    CREATE TABLE ai_query_logs (
       id INT IDENTITY(1,1) PRIMARY KEY,
       user_id INT NULL,
       conversation_id INT,
       message_id INT,
       query NVARCHAR(MAX) NULL,
       response NVARCHAR(MAX) NULL,
       sources NVARCHAR(MAX) NULL,
       rating INT NULL,
       created_at DATETIME2 NOT NULL DEFAULT GETDATE()
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_conversations')
BEGIN
    CREATE TABLE ai_conversations (
      id INT IDENTITY(1,1) PRIMARY KEY,
      user_id INT NOT NULL,
      title NVARCHAR(255) NULL,
      status NVARCHAR(20) DEFAULT 'active',
      created_at DATETIME2 DEFAULT GETDATE(),
      updated_at DATETIME2 DEFAULT GETDATE(),
      deleted_at DATETIME2 NULL
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_messages')
BEGIN
    CREATE TABLE ai_messages (
         id INT IDENTITY(1,1) PRIMARY KEY,
         conversation_id INT NOT NULL,
         sender NVARCHAR(10) NOT NULL,
         message NVARCHAR(MAX) NOT NULL,
         message_type NVARCHAR(20) DEFAULT 'ai',
         rating INT NULL,
         created_at DATETIME2 DEFAULT GETDATE()
    )
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_messages_conversation_id')
BEGIN
    CREATE INDEX IX_ai_messages_conversation_id ON ai_messages(conversation_id)
END;


IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_faqs')
BEGIN
CREATE TABLE ai_faqs (
    id INT IDENTITY(1,1) PRIMARY KEY,
    question NVARCHAR(MAX) NOT NULL,
    answer NVARCHAR(MAX) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    index_status VARCHAR(20) NOT NULL DEFAULT 'not_indexed',
    created_by INT NULL,
    updated_by INT NULL,
    created_at DATETIME2 NOT NULL DEFAULT GETDATE(),
    updated_at DATETIME2 NULL
)
END;

IF NOT EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_ai_faqs_status')
BEGIN
    ALTER TABLE ai_faqs ADD CONSTRAINT CK_ai_faqs_status CHECK (status IN ('draft','published'))
END;

IF NOT EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_ai_faq_index_status')
BEGIN
    ALTER TABLE ai_faqs ADD CONSTRAINT CK_ai_faq_index_status CHECK (index_status IN ('not_indexed','indexed','processing','failed'))
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_faqs_status')
BEGIN
    CREATE INDEX IX_ai_faqs_status ON ai_faqs(status)
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_faq_index_status')
BEGIN
    CREATE INDEX IX_ai_faq_index_status ON ai_faqs(index_status)
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_conversations_user_id')
BEGIN
    CREATE INDEX IX_ai_conversations_user_id ON ai_conversations(user_id)
END;

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_ai_conversations_deleted_at')
BEGIN
    CREATE INDEX IX_ai_conversations_deleted_at ON ai_conversations(deleted_at)
END;
