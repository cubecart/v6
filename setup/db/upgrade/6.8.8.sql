-- GHSA-2xjc-rv98-5c45: end every session, admin and customer, so nobody stays signed in on a session made before this release
DELETE FROM `CubeCart_sessions`; #EOQ
UPDATE `CubeCart_admin_users` SET `session_id` = '' WHERE `session_id` <> ''; #EOQ
