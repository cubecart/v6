-- GHSA-2xjc-rv98-5c45: end every back office session, so nobody stays signed in on a session made before this release
DELETE FROM `CubeCart_sessions` WHERE `admin_id` > 0 OR `session_data` LIKE '%"admin_id"%'; #EOQ
UPDATE `CubeCart_admin_users` SET `session_id` = '' WHERE `session_id` <> ''; #EOQ
