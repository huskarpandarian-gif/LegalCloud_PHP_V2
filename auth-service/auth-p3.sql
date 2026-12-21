-- Ejecutar en la base de autenticación V2 con el propietario de accounts.
BEGIN;
SET LOCAL lock_timeout='5s';
DO $$
BEGIN
 IF current_database() <> 'legalcloud_auth_v2' THEN
  RAISE EXCEPTION 'Selecciona legalcloud_auth_v2 en Query Tool';
 END IF;
END $$;
ALTER TABLE public.accounts ADD COLUMN IF NOT EXISTS password_origin text NOT NULL DEFAULT 'unknown'
 CHECK (password_origin IN ('unknown','temporary','personal','google'));
COMMIT;
