CREATE TABLE IF NOT EXISTS webapp_key (
    id INT NOT NULL PRIMARY KEY,
    public_key VARCHAR(100) NOT NULL,
    private_key TEXT NOT NULL
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS webapp_subscription (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    endpoint_hash CHAR(64) NOT NULL,
    endpoint VARCHAR(2048) NOT NULL,
    p256dh VARCHAR(100) NOT NULL,
    auth VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE INDEX idx_webapp_subscription_endpoint (endpoint_hash),
    INDEX idx_webapp_subscription_user (id_user)
) DEFAULT CHARSET=utf8mb4;
