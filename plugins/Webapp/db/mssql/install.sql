IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'webapp_key')
BEGIN
    CREATE TABLE webapp_key (
        id INT NOT NULL PRIMARY KEY,
        public_key VARCHAR(100) NOT NULL,
        private_key VARCHAR(MAX) NOT NULL
    )
END;

IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'webapp_subscription')
BEGIN
    CREATE TABLE webapp_subscription (
        id INT IDENTITY(1,1) PRIMARY KEY,
        id_user INT NOT NULL,
        endpoint_hash CHAR(64) NOT NULL,
        endpoint VARCHAR(2048) NOT NULL,
        p256dh VARCHAR(100) NOT NULL,
        auth VARCHAR(50) NOT NULL,
        created_at DATETIME2 NOT NULL
    )
    CREATE UNIQUE INDEX idx_webapp_subscription_endpoint ON webapp_subscription (endpoint_hash)
    CREATE INDEX idx_webapp_subscription_user ON webapp_subscription (id_user)
END;
