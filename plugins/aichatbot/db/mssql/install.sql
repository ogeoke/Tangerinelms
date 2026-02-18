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
          created_at DATETIME NOT NULL DEFAULT GETDATE()
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_chunks')
BEGIN
    CREATE TABLE ai_chunks (
       id INT IDENTITY(1,1) PRIMARY KEY,
       document_id INT NOT NULL,
       content NVARCHAR(MAX) NOT NULL,
       embedding NVARCHAR(MAX) NOT NULL,
       metadata NVARCHAR(MAX) NULL,
       created_at DATETIME NOT NULL DEFAULT GETDATE()
    )
END;

CREATE INDEX IX_ai_chunks_document_id ON ai_chunks(document_id);
ALTER TABLE ai_chunks ADD CONSTRAINT FK_ai_chunks_documents FOREIGN KEY (document_id) REFERENCES ai_documents(id) ON DELETE CASCADE;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_query_logs')
BEGIN
    CREATE TABLE ai_query_logs (
       id INT IDENTITY(1,1) PRIMARY KEY,
       user_id INT NULL,
       query NVARCHAR(MAX) NULL,
       response NVARCHAR(MAX) NULL,
       sources NVARCHAR(MAX) NULL,  -- JSON stored as text
       rating INT NULL,
       created_at DATETIME NOT NULL DEFAULT GETDATE()
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_conversations')
BEGIN
    CREATE TABLE ai_conversations (
      id INT IDENTITY(1,1) PRIMARY KEY,
      user_id INT NOT NULL,
      title NVARCHAR(255) NULL,
      status NVARCHAR(20) DEFAULT 'active',
      created_at DATETIME DEFAULT GETDATE(),
      updated_at DATETIME DEFAULT GETDATE()
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'ai_messages')
BEGIN
    CREATE TABLE ai_messages (
         id INT IDENTITY(1,1) PRIMARY KEY,
         conversation_id INT NOT NULL,
         sender NVARCHAR(10) NOT NULL, -- 'user' or 'ai'
         message NVARCHAR(MAX) NOT NULL,
         created_at DATETIME DEFAULT GETDATE()
    )
END;

CREATE INDEX IX_ai_messages_conversation_id ON ai_messages(conversation_id);
