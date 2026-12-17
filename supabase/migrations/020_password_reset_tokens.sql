-- Ambo University CMS - Self-service password reset tokens & throttling
--   * Users who already have a verified/registered email on profiles.email can request
--     a single-use 10-character reset code from login.html.
--   * Only the SHA-256 hash is stored; codes expire after 30 minutes and burn after 5 wrong guesses.
--   * Protected with RLS (no public policies): only the PHP API accesses this table.

create table if not exists public.password_reset_tokens (
  id uuid primary key default gen_random_uuid(),
  profile_id uuid not null references public.profiles(id) on delete cascade,
  code_hash text not null,
  requested_at timestamptz not null default now(),
  expires_at timestamptz not null,
  used_at timestamptz,
  attempts integer not null default 0,
  delivered_to text
);

create unique index if not exists uq_one_live_password_reset
  on public.password_reset_tokens(profile_id) where used_at is null;

alter table public.password_reset_tokens enable row level security;

-- Allow 'forgot' and 'reset' throttle records alongside 'login' and 'activate'.
do $$
declare
  c record;
begin
  for c in
    select conname
    from pg_constraint
    where conrelid = 'public.auth_attempts'::regclass
      and contype = 'c'
      and pg_get_constraintdef(oid) ilike '%kind%'
  loop
    execute format('alter table public.auth_attempts drop constraint %I', c.conname);
  end loop;
end $$;

alter table public.auth_attempts
  add constraint auth_attempts_kind_check
  check (kind in ('login', 'activate', 'forgot', 'reset'));
