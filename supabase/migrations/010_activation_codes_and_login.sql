-- Ambo University CMS - Real login: one-time activation codes (decided 6 Dec 2026)
--   * Students here rarely open their university mailbox, so an emailed confirmation link
--     would lock most of them out. Instead the sysadmin or HoD issues a single-use code,
--     delivered by SMS to the person's +251 number or through the Telegram bot.
--   * First login is institutional ID + that code, and the person sets their own password
--     there and then. After that it is ID + their password, nothing else.
--   * The university portal password is never asked for and never stored. A student's
--     portal secret must not cross into this system: a breach here would otherwise become
--     a breach of their grades, registration and mail.
--   * Passwords live in Supabase Auth, never in this schema. profiles.auth_email is the
--     address Supabase Auth knows the person by; people never see or type it.

-- 1. How a profile maps to its Supabase Auth login, and whether it has been claimed yet
alter table public.profiles add column if not exists auth_email text;
create unique index if not exists uq_profiles_auth_email on public.profiles(lower(auth_email));
alter table public.profiles add column if not exists activated_at timestamptz;

-- 2. Activation codes. Only the hash is kept, so a copy of this table does not let
--    anyone log in; a code is single-use, expires, and tolerates few wrong guesses.
create table if not exists public.activation_codes (
  id uuid primary key default gen_random_uuid(),
  profile_id uuid not null references public.profiles(id) on delete cascade,
  code_hash text not null,
  issued_by uuid references public.profiles(id) on delete set null,
  issued_at timestamptz not null default now(),
  expires_at timestamptz not null,
  used_at timestamptz,
  attempts integer not null default 0,
  -- Where it was sent, masked for the audit trail: "+2519****44", "Telegram", "shown on screen".
  delivered_to text
);

-- Issuing a new code retires any earlier one, so a person never has two live codes.
create unique index if not exists uq_one_live_activation_code
  on public.activation_codes(profile_id) where used_at is null;

-- 3. Failed sign-in and activation attempts, for throttling.
create table if not exists public.auth_attempts (
  id bigserial primary key,
  identifier text not null,
  kind text not null check (kind in ('login', 'activate')),
  succeeded boolean not null default false,
  attempted_at timestamptz not null default now()
);
create index if not exists idx_auth_attempts_lookup
  on public.auth_attempts(identifier, kind, attempted_at desc);

-- 4. Only the PHP API touches these, over the pooler connection, which is not subject to
--    row-level security. RLS on with no policy means the public REST API cannot read them.
alter table public.activation_codes enable row level security;
alter table public.auth_attempts enable row level security;
