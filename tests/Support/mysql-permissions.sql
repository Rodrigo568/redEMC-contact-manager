GRANT SELECT ON performance_schema.data_lock_waits TO 'contacts_test'@'%';

CREATE USER 'contacts_insert_only'@'%' IDENTIFIED BY 'local_test_insert_only_password';
GRANT INSERT ON contacts_test.contacts TO 'contacts_insert_only'@'%';

CREATE USER 'contacts_api_test'@'%' IDENTIFIED BY 'local_test_api_password';
GRANT SELECT, INSERT, UPDATE (name, email, phone), DELETE ON contacts_test.contacts TO 'contacts_api_test'@'%';
