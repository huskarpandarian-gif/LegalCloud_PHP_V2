CREATE TABLE public.conversations (
  id text NOT NULL,
  organization_id text NOT NULL,
  user_id text NOT NULL,
  case_id text,
  title text NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  updated_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT conversations_pkey PRIMARY KEY (id)
);
CREATE INDEX conversations_org_user_idx ON public.conversations USING btree (organization_id, user_id);

CREATE TABLE public.assistant_messages (
  id text NOT NULL,
  organization_id text NOT NULL,
  conversation_id text NOT NULL,
  role text NOT NULL,
  content text NOT NULL,
  status text DEFAULT 'completed'::text NOT NULL,
  citations jsonb DEFAULT '[]'::jsonb NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT assistant_messages_pkey PRIMARY KEY (id),
  CONSTRAINT assistant_messages_conversation_id_conversations_id_fk FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
);
CREATE INDEX assistant_messages_conv_idx ON public.assistant_messages USING btree (conversation_id);

