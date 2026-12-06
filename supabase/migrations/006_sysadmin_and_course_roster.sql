-- Ambo University CMS - System administrator role and per-semester course roster
-- Decided 5 Dec 2026:
--   * A 'sysadmin' role (University ICT) manages accounts, roles, the current semester
--     and roster imports. It NEVER reads complaints: no statements, names or evidence.
--   * Giving anyone the asdc, president or sysadmin role needs a second sysadmin to approve.
--   * There is no Registrar login. Each HoD keeps their own department's roster each
--     semester, usually by uploading the Registrar's spreadsheet. Teachers are matched
--     by staff ID, never by name.
--   * Every administrative action is written to an append-only log.

begin;

-- 1. Roles and account status
alter table public.profiles drop constraint if exists profiles_role_check;
alter table public.profiles add constraint profiles_role_check
  check (role in ('student', 'teacher', 'hod', 'gender', 'asdc', 'president', 'sysadmin'));
alter table public.profiles add column if not exists is_active boolean not null default true;
create unique index if not exists uq_profiles_institutional_id on public.profiles(lower(institutional_id));

-- 2. Settings the sysadmin controls (e.g. the current semester)
create table if not exists public.app_settings (
  key text primary key,
  value text not null,
  updated_by uuid references public.profiles(id) on delete set null,
  updated_at timestamptz not null default now()
);
insert into public.app_settings (key, value) values ('current_semester', '2026/27-S1')
on conflict (key) do nothing;

-- 3. Course roster: one row per teacher per course section per semester
create table if not exists public.course_offerings (
  id uuid primary key default gen_random_uuid(),
  department text not null,
  semester text not null check (semester ~ '^[0-9]{4}/[0-9]{2}-S[123]$'),
  course_code text not null check (length(course_code) between 1 and 20),
  course_name text,
  section text not null default 'A',
  teacher_uuid uuid not null references public.profiles(id) on delete restrict,
  source text not null default 'manual' check (source in ('manual', 'import')),
  created_by uuid references public.profiles(id) on delete set null,
  created_at timestamptz not null default now()
);
create unique index if not exists uq_course_offering
  on public.course_offerings(department, semester, upper(course_code), upper(section), teacher_uuid);
create index if not exists idx_course_offerings_lookup
  on public.course_offerings(department, semester, upper(course_code));

-- 4. Role changes that need a second sysadmin
create table if not exists public.role_change_requests (
  id uuid primary key default gen_random_uuid(),
  target_uuid uuid not null references public.profiles(id) on delete cascade,
  from_role text not null,
  to_role text not null,
  reason text not null,
  status text not null default 'pending' check (status in ('pending', 'approved', 'rejected')),
  requested_by uuid not null references public.profiles(id),
  requested_at timestamptz not null default now(),
  decided_by uuid references public.profiles(id),
  decided_at timestamptz,
  -- the two-person rule, enforced by the database as well as the code
  constraint role_change_two_people check (decided_by is null or decided_by <> requested_by)
);
create unique index if not exists uq_one_pending_request_per_user
  on public.role_change_requests(target_uuid) where status = 'pending';

-- 5. Append-only log of administrative actions
create table if not exists public.admin_audit_log (
  id bigserial primary key,
  actor_uuid uuid references public.profiles(id) on delete set null,
  actor_role text not null,
  action text not null,
  target_type text not null,
  target_id text,
  details jsonb not null default '{}'::jsonb,
  created_at timestamptz not null default now()
);

create or replace function public.admin_audit_log_is_append_only()
returns trigger language plpgsql as $$
begin
  raise exception 'admin_audit_log is append-only';
end $$;
drop trigger if exists trg_admin_audit_log_no_change on public.admin_audit_log;
create trigger trg_admin_audit_log_no_change
  before update or delete on public.admin_audit_log
  for each row execute function public.admin_audit_log_is_append_only();

-- 6. Row-level security. The PHP API does the writes; these policies limit direct reads.
alter table public.app_settings enable row level security;
alter table public.course_offerings enable row level security;
alter table public.role_change_requests enable row level security;
alter table public.admin_audit_log enable row level security;

drop policy if exists "settings_read" on public.app_settings;
create policy "settings_read" on public.app_settings for select using (auth.uid() is not null);

-- HoD: own department; teachers: their own rows; sysadmin: all. Students see teacher
-- names for their course through the PHP API only.
drop policy if exists "offerings_read" on public.course_offerings;
create policy "offerings_read" on public.course_offerings for select using (
  public.current_cms_role() = 'sysadmin'
  or teacher_uuid = auth.uid()
  or (public.current_cms_role() = 'hod'
      and department = (select p.department from public.profiles p where p.id = auth.uid()))
);

drop policy if exists "role_requests_sysadmin" on public.role_change_requests;
create policy "role_requests_sysadmin" on public.role_change_requests
  for select using (public.current_cms_role() = 'sysadmin');

drop policy if exists "admin_log_read" on public.admin_audit_log;
create policy "admin_log_read" on public.admin_audit_log
  for select using (public.current_cms_role() in ('sysadmin', 'president'));

-- The sysadmin reads the staff directory but not complaints: cms_can_view_complaint()
-- (migration 005) has no sysadmin branch, so it returns false for them on purpose.
drop policy if exists "profiles_self_select" on public.profiles;
create policy "profiles_self_select" on public.profiles
for select using (
  id = auth.uid()
  or public.current_cms_role() in ('hod', 'gender', 'asdc', 'president', 'sysadmin')
);

commit;
