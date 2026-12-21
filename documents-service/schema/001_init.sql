CREATE TABLE public.categories (
  id text NOT NULL,
  organization_id text NOT NULL,
  name text NOT NULL,
  description text,
  color text DEFAULT '#263A32'::text NOT NULL,
  active boolean DEFAULT true NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  updated_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT categories_pkey PRIMARY KEY (id)
);
CREATE INDEX categories_org_idx ON public.categories USING btree (organization_id);

CREATE TABLE public.cases (
  id text NOT NULL,
  organization_id text NOT NULL,
  reference text NOT NULL,
  title text NOT NULL,
  description text,
  status text DEFAULT 'draft'::text NOT NULL,
  matter text DEFAULT 'civil'::text NOT NULL,
  sub_matter text,
  category_id text,
  owner_id text NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  updated_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT cases_pkey PRIMARY KEY (id)
);
CREATE INDEX cases_org_idx ON public.cases USING btree (organization_id);

CREATE TABLE public.documents (
  id text NOT NULL,
  organization_id text NOT NULL,
  case_id text NOT NULL,
  category_id text,
  title text NOT NULL,
  description text,
  mime_type text NOT NULL,
  size_bytes integer DEFAULT 0 NOT NULL,
  status text DEFAULT 'stored'::text NOT NULL,
  current_version_id text,
  archived_at timestamp with time zone,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  updated_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT documents_pkey PRIMARY KEY (id),
  CONSTRAINT documents_case_id_cases_id_fk FOREIGN KEY (case_id) REFERENCES cases(id) ON DELETE CASCADE
);
CREATE INDEX documents_org_idx ON public.documents USING btree (organization_id);
CREATE INDEX documents_case_idx ON public.documents USING btree (case_id);

CREATE TABLE public.document_versions (
  id text NOT NULL,
  organization_id text NOT NULL,
  document_id text NOT NULL,
  version_number integer DEFAULT 1 NOT NULL,
  file_name text NOT NULL,
  mime_type text NOT NULL,
  size_bytes integer DEFAULT 0 NOT NULL,
  checksum text NOT NULL,
  change_note text,
  uploaded_by text NOT NULL,
  content_base64 text DEFAULT ''::text NOT NULL,
  extracted_text text DEFAULT ''::text NOT NULL,
  pages jsonb DEFAULT '[]'::jsonb NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT document_versions_pkey PRIMARY KEY (id),
  CONSTRAINT document_versions_document_id_documents_id_fk FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
);
CREATE INDEX document_versions_doc_idx ON public.document_versions USING btree (document_id);

CREATE TABLE public.processing_jobs (
  id text NOT NULL,
  organization_id text NOT NULL,
  document_id text NOT NULL,
  version_id text NOT NULL,
  type text DEFAULT 'text_extraction'::text NOT NULL,
  status text DEFAULT 'queued'::text NOT NULL,
  progress integer DEFAULT 0 NOT NULL,
  result_text text,
  error_code text,
  message text,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  completed_at timestamp with time zone,
  CONSTRAINT processing_jobs_pkey PRIMARY KEY (id),
  CONSTRAINT processing_jobs_document_id_documents_id_fk FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
  CONSTRAINT processing_jobs_version_id_document_versions_id_fk FOREIGN KEY (version_id) REFERENCES document_versions(id) ON DELETE CASCADE
);
CREATE INDEX processing_jobs_org_idx ON public.processing_jobs USING btree (organization_id);

CREATE TABLE public.notifications (
  id text NOT NULL,
  organization_id text NOT NULL,
  user_id text NOT NULL,
  type text NOT NULL,
  title text NOT NULL,
  body text NOT NULL,
  resource_type text,
  resource_id text,
  read_at timestamp with time zone,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT notifications_pkey PRIMARY KEY (id)
);
CREATE INDEX notifications_user_idx ON public.notifications USING btree (organization_id, user_id);

CREATE TABLE public.search_history (
  id text NOT NULL,
  organization_id text NOT NULL,
  user_id text NOT NULL,
  query text NOT NULL,
  mode text DEFAULT 'hybrid'::text NOT NULL,
  total_hits integer DEFAULT 0 NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT search_history_pkey PRIMARY KEY (id)
);
CREATE INDEX search_history_org_idx ON public.search_history USING btree (organization_id);

