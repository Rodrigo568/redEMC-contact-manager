GRANT SELECT ON performance_schema.data_lock_waits TO 'contacts_test'@'%';

CREATE USER 'contacts_insert_only'@'%' IDENTIFIED BY 'local_test_insert_only_password';
GRANT INSERT ON contacts_test.contacts TO 'contacts_insert_only'@'%';
