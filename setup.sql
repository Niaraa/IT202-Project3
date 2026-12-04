CREATE TABLE IF NOT EXISTS project3_chat (
    username VARCHAR(50) PRIMARY KEY,
    password_hash VARCHAR(255) NOT NULL,
    chat_message TEXT NOT NULL
) DEFAULT CHARSET=utf8mb4;
