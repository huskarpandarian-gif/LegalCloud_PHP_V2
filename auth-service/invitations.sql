BEGIN;
LOCK TABLE users IN ACCESS EXCLUSIVE MODE;
CREATE TABLE IF NOT EXISTS organization_invitations (
 id text PRIMARY KEY, organization_id text NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
 email text NOT NULL, role text NOT NULL CHECK(role IN ('administrator','consultant','analyst','records_manager')),
 invited_by text NOT NULL, token_hash text UNIQUE,
 status text NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','cancelled','accepted')),
 created_at timestamptz NOT NULL DEFAULT now(), sent_at timestamptz NOT NULL DEFAULT now(),
 expires_at timestamptz NOT NULL, accepted_by text, resolved_at timestamptz,
 delivery text NOT NULL DEFAULT 'sending' CHECK(delivery IN ('sending','sent','failed')),
 attempts integer NOT NULL DEFAULT 1
);
CREATE UNIQUE INDEX IF NOT EXISTS invitation_open ON organization_invitations(organization_id,lower(email)) WHERE status='pending';
CREATE UNIQUE INDEX IF NOT EXISTS users_org_mail ON users(organization_id,lower(email));
CREATE UNIQUE INDEX IF NOT EXISTS users_org_google ON users(organization_id,uid);
CREATE UNIQUE INDEX IF NOT EXISTS users_local_mail ON users(lower(email)) WHERE coalesce(uid,'')='';
CREATE UNIQUE INDEX IF NOT EXISTS users_password_mail ON users(lower(email)) WHERE password_hash<>'';
ALTER TABLE users DROP CONSTRAINT IF EXISTS users_email_unique, DROP CONSTRAINT IF EXISTS users_uid_unique;
DO $$ DECLARE r record; BEGIN
 FOR r IN SELECT grantee FROM information_schema.role_table_grants WHERE table_schema='public' AND table_name='users' AND privilege_type='UPDATE' AND grantee <> 'PUBLIC' LOOP
 EXECUTE format('GRANT SELECT, INSERT, UPDATE ON organization_invitations TO %I',r.grantee); END LOOP; END $$;
COMMIT;
