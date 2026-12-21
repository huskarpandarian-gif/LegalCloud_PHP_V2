\set ON_ERROR_STOP on
\getenv pw AUTH_SQL_PASSWORD
CREATE ROLE lc_auth LOGIN PASSWORD :'pw';
CREATE DATABASE legalcloud_auth_v2;
REVOKE CONNECT ON DATABASE legalcloud_auth_v2 FROM PUBLIC;
GRANT CONNECT ON DATABASE legalcloud_auth_v2 TO lc_auth;
\connect legalcloud_auth_v2
\i /setup/auth-001_init.sql
\i /setup/auth-invitations.sql
\i /setup/auth-accounts.sql
\i /setup/auth-auth-p3.sql
GRANT USAGE ON SCHEMA public TO lc_auth;
GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA public TO lc_auth;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO lc_auth;
\getenv pw DOCUMENTS_SQL_PASSWORD
CREATE ROLE lc_documents LOGIN PASSWORD :'pw';
CREATE DATABASE legalcloud_documents_v2;
REVOKE CONNECT ON DATABASE legalcloud_documents_v2 FROM PUBLIC;
GRANT CONNECT ON DATABASE legalcloud_documents_v2 TO lc_documents;
\connect legalcloud_documents_v2
\i /setup/documents-001_init.sql
GRANT USAGE ON SCHEMA public TO lc_documents;
GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA public TO lc_documents;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO lc_documents;
\getenv pw AI_SQL_PASSWORD
CREATE ROLE lc_ai LOGIN PASSWORD :'pw';
CREATE DATABASE legalcloud_ai_v2;
REVOKE CONNECT ON DATABASE legalcloud_ai_v2 FROM PUBLIC;
GRANT CONNECT ON DATABASE legalcloud_ai_v2 TO lc_ai;
\connect legalcloud_ai_v2
\i /setup/ai-001_init.sql
GRANT USAGE ON SCHEMA public TO lc_ai;
GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA public TO lc_ai;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO lc_ai;
