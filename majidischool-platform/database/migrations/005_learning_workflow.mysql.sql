CREATE TABLE IF NOT EXISTS learning_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    game_id BIGINT UNSIGNED NOT NULL,
    exercise_key VARCHAR(100) NOT NULL,
    active_slot INTEGER NULL DEFAULT 1,
    started_at DATETIME NOT NULL,
    last_activity_at DATETIME NOT NULL,
    completed_at DATETIME NULL,
    activity_seconds INTEGER NOT NULL DEFAULT 0,
    event_sequence INTEGER NOT NULL DEFAULT 0,
    writer_token VARCHAR(48) NOT NULL,
    correct_count INTEGER NULL,
    incorrect_count INTEGER NULL,
    score INTEGER NULL,
    progress INTEGER NULL,
    result_code VARCHAR(20) NULL,
    milestone VARCHAR(100) NULL,
    UNIQUE (user_id, game_id, exercise_key, active_slot),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS game_working_copies (
    game_id BIGINT UNSIGNED PRIMARY KEY,
    draft_json TEXT NOT NULL,
    FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
