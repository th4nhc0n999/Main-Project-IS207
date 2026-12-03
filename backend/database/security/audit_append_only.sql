-- Run with a deployment DBA account on the intended MedSi database.
-- Runtime credentials must have SELECT, INSERT on audit_logs, without database-
-- wide UPDATE/DELETE/DROP/ALTER/TRIGGER privileges. Use separate migration credentials.
-- These triggers additionally protect against accidental UPDATE/DELETE through raw SQL.
-- They deliberately prevent audit cleanup; tests should use transaction rollback.
DELIMITER $$
CREATE TRIGGER medsi_audit_no_update
BEFORE UPDATE ON audit_logs FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only';
END$$
CREATE TRIGGER medsi_audit_no_delete
BEFORE DELETE ON audit_logs FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only';
END$$
DELIMITER ;
