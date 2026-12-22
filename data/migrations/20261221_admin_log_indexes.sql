-- Additive indexes for stable chronological filtering; no log rows are changed.
SET @db_name := DATABASE();
SET @has_user_time_id := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=@db_name AND table_name='user_logs' AND index_name='idx_user_logs_created_id');
SET @sql := IF(@has_user_time_id=0,'ALTER TABLE user_logs ADD INDEX idx_user_logs_created_id (created_at, id)','SELECT 1'); PREPARE q FROM @sql; EXECUTE q; DEALLOCATE PREPARE q;
SET @has_admin_time_id := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=@db_name AND table_name='admin_action_logs' AND index_name='idx_admin_logs_created_id');
SET @sql := IF(@has_admin_time_id=0,'ALTER TABLE admin_action_logs ADD INDEX idx_admin_logs_created_id (created_at, id)','SELECT 1'); PREPARE q FROM @sql; EXECUTE q; DEALLOCATE PREPARE q;
