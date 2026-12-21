-- Ejecutar una vez en legalcloud_auth, después de invitations.sql.
BEGIN;
LOCK TABLE users, organization_invitations, access_tokens IN ACCESS EXCLUSIVE MODE;
DO $$
BEGIN
 IF EXISTS (SELECT 1 FROM users GROUP BY lower(trim(email))
    HAVING count(DISTINCT coalesce(nullif(uid,''),''))>1
       OR count(*) FILTER (WHERE password_hash<>'')>1
       OR (count(*)>1 AND bool_or(coalesce(uid,'')='')))
 OR EXISTS (SELECT 1 FROM users WHERE coalesce(uid,'')<>'' GROUP BY uid HAVING count(DISTINCT lower(trim(email)))>1)
 OR EXISTS (SELECT 1 FROM users WHERE trim(email)='' OR (coalesce(uid,'')='' AND coalesce(password_hash,'')='')) THEN
   RAISE EXCEPTION 'Identidades ambiguas o sin credenciales. Revisar manualmente antes de migrar.';
 END IF;
END $$;
CREATE TABLE accounts (
 id text PRIMARY KEY, email text NOT NULL UNIQUE CHECK (email=lower(trim(email))),
 name text NOT NULL, password_hash text NOT NULL DEFAULT '', google_uid text UNIQUE,
 verified_at timestamptz, created_at timestamptz NOT NULL DEFAULT now(),
 CHECK(password_hash<>'' OR google_uid IS NOT NULL)
);
INSERT INTO accounts(id,email,name,password_hash,google_uid,verified_at,created_at)
 SELECT DISTINCT ON (lower(trim(email))) gen_random_uuid()::text,lower(trim(email)),name,password_hash,nullif(uid,''),
 CASE WHEN nullif(uid,'') IS NOT NULL THEN now() END,created_at
 FROM users ORDER BY lower(trim(email)),created_at,id;
DROP INDEX IF EXISTS users_local_mail;
DROP INDEX IF EXISTS users_password_mail;
ALTER TABLE users ADD COLUMN account_id text REFERENCES accounts(id);
UPDATE users u SET account_id=a.id, email=a.email, uid=NULL,password_hash='' FROM accounts a
 WHERE lower(trim(u.email))=a.email;
ALTER TABLE users ALTER COLUMN account_id SET NOT NULL;
ALTER TABLE users ADD UNIQUE(account_id,organization_id);
CREATE TABLE account_resets (
 account_id text PRIMARY KEY REFERENCES accounts(id) ON DELETE CASCADE,
 new_email text, token_hash text NOT NULL UNIQUE, expires_at timestamptz NOT NULL, sent_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE account_attempts (bucket text PRIMARY KEY, hits int NOT NULL, until_at timestamptz NOT NULL);
-- Mantener permisos del rol de servicio cuando pgAdmin ejecuta el script como postgres.
DO $$
DECLARE r record;
BEGIN
 FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
 WHERE table_schema='public' AND table_name='users' AND privilege_type='UPDATE'
 AND grantee<>'PUBLIC' AND grantee<>current_user LOOP
   EXECUTE format('GRANT SELECT, INSERT, UPDATE ON accounts TO %I',r.grantee);
   EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON account_resets, account_attempts TO %I',r.grantee);
 END LOOP;
END $$;
-- Invalidar sesiones antiguas al cambiar el alcance de la identidad.
DELETE FROM access_tokens;
COMMIT;
