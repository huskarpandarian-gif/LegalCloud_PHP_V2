CREATE TABLE public.organizations (
  id text NOT NULL,
  name text NOT NULL,
  slug text NOT NULL,
  status text DEFAULT 'active'::text NOT NULL,
  plan text DEFAULT 'free'::text NOT NULL,
  icon text DEFAULT 'building'::text NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  updated_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT organizations_pkey PRIMARY KEY (id),
  CONSTRAINT organizations_slug_unique UNIQUE (slug)
);

CREATE TABLE public.users (
  id text NOT NULL,
  uid text,
  organization_id text NOT NULL,
  name text NOT NULL,
  email text NOT NULL,
  password_hash text DEFAULT ''::text NOT NULL,
  role text DEFAULT 'consultant'::text NOT NULL,
  status text DEFAULT 'active'::text NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  updated_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT users_pkey PRIMARY KEY (id),
  CONSTRAINT users_uid_unique UNIQUE (uid),
  CONSTRAINT users_email_unique UNIQUE (email),
  CONSTRAINT users_organization_id_organizations_id_fk FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
);
CREATE INDEX users_org_idx ON public.users USING btree (organization_id);

CREATE TABLE public.access_tokens (
  token_hash text NOT NULL,
  user_id text NOT NULL,
  organization_id text NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  expires_at timestamp with time zone NOT NULL,
  CONSTRAINT access_tokens_pkey PRIMARY KEY (token_hash),
  CONSTRAINT access_tokens_user_id_users_id_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT access_tokens_organization_id_organizations_id_fk FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
);
CREATE INDEX access_tokens_user_idx ON public.access_tokens USING btree (user_id);

CREATE TABLE public.super_admins (
  id text NOT NULL,
  name text NOT NULL,
  email text NOT NULL,
  password_hash text NOT NULL,
  status text DEFAULT 'active'::text NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT super_admins_pkey PRIMARY KEY (id),
  CONSTRAINT super_admins_email_unique UNIQUE (email)
);

CREATE TABLE public.super_admin_sessions (
  session_hash text NOT NULL,
  super_admin_id text NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  expires_at timestamp with time zone NOT NULL,
  flash text,
  CONSTRAINT super_admin_sessions_pkey PRIMARY KEY (session_hash),
  CONSTRAINT super_admin_sessions_super_admin_id_super_admins_id_fk FOREIGN KEY (super_admin_id) REFERENCES super_admins(id) ON DELETE CASCADE
);

CREATE TABLE public.audit_events (
  id text NOT NULL,
  organization_id text NOT NULL,
  actor_id text,
  action text NOT NULL,
  resource_type text NOT NULL,
  resource_id text,
  changes jsonb,
  ip_address text,
  occurred_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT audit_events_pkey PRIMARY KEY (id),
  CONSTRAINT audit_events_organization_id_organizations_id_fk FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
);
CREATE INDEX audit_events_org_time_idx ON public.audit_events USING btree (organization_id, occurred_at);

CREATE TABLE public.audit_log (
  id bigserial NOT NULL,
  fecha_hora timestamp with time zone DEFAULT now() NOT NULL,
  usuario_id text,
  usuario_nombre text DEFAULT 'Sistema'::text NOT NULL,
  rol text DEFAULT 'anonymous'::text NOT NULL,
  accion text NOT NULL,
  tipo_objeto text NOT NULL,
  objeto_id text,
  objeto_nombre text,
  detalle jsonb,
  ip text,
  workspace_id text NOT NULL,
  CONSTRAINT audit_log_pkey PRIMARY KEY (id),
  CONSTRAINT audit_log_workspace_id_organizations_id_fk FOREIGN KEY (workspace_id) REFERENCES organizations(id)
);
CREATE INDEX audit_log_workspace_fecha_idx ON public.audit_log USING btree (workspace_id, fecha_hora);
CREATE INDEX audit_log_workspace_tipo_fecha_idx ON public.audit_log USING btree (workspace_id, tipo_objeto, fecha_hora);
CREATE INDEX audit_log_workspace_usuario_fecha_idx ON public.audit_log USING btree (workspace_id, usuario_id, fecha_hora);
CREATE INDEX audit_log_workspace_accion_idx ON public.audit_log USING btree (workspace_id, accion);

-- Protección estricta de solo lectura (append-only): nadie puede editar ni eliminar filas
CREATE OR REPLACE FUNCTION public.prevent_audit_log_mutation()
RETURNS TRIGGER AS $$
BEGIN
  RAISE EXCEPTION 'audit_log es inmutable (solo lectura): no se permite % sobre registros de auditoría.', TG_OP
    USING ERRCODE = '42501';
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_audit_log_no_update ON public.audit_log;
CREATE TRIGGER trg_audit_log_no_update
  BEFORE UPDATE ON public.audit_log
  FOR EACH ROW
  EXECUTE FUNCTION public.prevent_audit_log_mutation();

DROP TRIGGER IF EXISTS trg_audit_log_no_delete ON public.audit_log;
CREATE TRIGGER trg_audit_log_no_delete
  BEFORE DELETE ON public.audit_log
  FOR EACH ROW
  EXECUTE FUNCTION public.prevent_audit_log_mutation();
