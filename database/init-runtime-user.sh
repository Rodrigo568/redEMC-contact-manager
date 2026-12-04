#!/usr/bin/env bash

# The MySQL image sources this non-executable hook after loading the schema.
(
    database=${MYSQL_DATABASE//\`/\`\`}
    username=${DB_USERNAME//\'/\'\'}
    password=${DB_PASSWORD//\'/\'\'}

    docker_process_sql --binary-mode <<SQL
SET SESSION sql_mode = 'NO_BACKSLASH_ESCAPES';
CREATE USER '$username'@'%' IDENTIFIED BY '$password';
GRANT SELECT, DELETE, INSERT (name, email, phone), UPDATE (name, email, phone)
    ON \`$database\`.contacts TO '$username'@'%';
SQL
)
