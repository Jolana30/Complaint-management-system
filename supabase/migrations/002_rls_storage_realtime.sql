-- Ambo University CMS - Row Level Security, Blind Review View, Storage & Realtime

-- 1. Teacher Blind-Review Safe View (database-level redaction of sealed identities)
create or replace view public.v_teacher_complaints as
select
  c.id,
  case
    when c.is_identity_sealed or c.severity = 'serious' then 'Verified Enrolled Student'
    else c.student_name
  end as student_name,
  case
    when c.is_identity_sealed or c.severity = 'serious' then '[Redacted under Senate Code]'
    else c.student_id
  end as student_id,
  c.department,
  c.course,
  c.category,
  c.track,
  c.is_identity_sealed,
  c.severity,
  c.urgency,
  c.title,
  c.message,
  c.status,
  c.assigned_teacher_uuid,
  c.assigned_teacher,
  c.admin_remark,
  c.teacher_reply,
  c.teacher_attachment,
  c.attachment_name,
  c.submitted_date,
  c.incident_date,
  c.sla_due_at,
  c.appeal_deadline_at,
  c.created_at,
  c.updated_at
from public.complaints c;

-- 2. Enable RLS
alter table public.profiles enable row level security;
alter table public.complaints enable row level security;
alter table public.complaint_timeline enable row level security;
alter table public.complaint_attachments enable row level security;
alter table public.notification_outbox enable row level security;
alter table public.telegram_link_tokens enable row level security;

-- Helper to inspect current user's role from public.profiles
create or replace function public.current_cms_role()
returns text
language sql
stable
security definer
set search_path = public
as $$
  select role from public.profiles where id = auth.uid() limit 1;
$$;

-- Profiles: users can view/update their own notification prefs; institutional leaders can read directory
drop policy if exists "profiles_self_select" on public.profiles;
create policy "profiles_self_select" on public.profiles
for select using (
  id = auth.uid()
  or public.current_cms_role() in ('admin', 'gender', 'committee', 'president')
);

drop policy if exists "profiles_self_update" on public.profiles;
create policy "profiles_self_update" on public.profiles
for update using (id = auth.uid())
with check (id = auth.uid());

-- Complaints: students see own; HoD/Gender/ASDC/President see institutional scope; teachers must use PHP API or v_teacher_complaints
drop policy if exists "complaints_student_own" on public.complaints;
create policy "complaints_student_own" on public.complaints
for select using (
  student_uuid = auth.uid()
  or public.current_cms_role() in ('admin', 'gender', 'committee', 'president')
);

-- Timeline: visible to complaint owner or institutional reviewers
drop policy if exists "timeline_authorized_read" on public.complaint_timeline;
create policy "timeline_authorized_read" on public.complaint_timeline
for select using (
  exists (
    select 1 from public.complaints c
    where c.id = complaint_id
      and (
        c.student_uuid = auth.uid()
        or c.assigned_teacher_uuid = auth.uid()
        or public.current_cms_role() in ('admin', 'gender', 'committee', 'president')
      )
  )
);

-- Outbox: users can view delivery status for their own complaints or notifications addressed to them
drop policy if exists "outbox_authorized_read" on public.notification_outbox;
create policy "outbox_authorized_read" on public.notification_outbox
for select using (
  recipient_uuid = auth.uid()
  or public.current_cms_role() in ('admin', 'gender', 'committee', 'president')
);

-- 3. Private Storage Bucket for Evidence Files (5 MB cap)
insert into storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
values (
  'complaint-evidence',
  'complaint-evidence',
  false,
  5242880,
  array[
    'application/pdf',
    'image/jpeg',
    'image/png',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'audio/mpeg',
    'audio/mp4'
  ]
)
on conflict (id) do nothing;

-- 4. Enable Realtime Broadcast on complaints and complaint_timeline
do $$
begin
  if not exists (
    select 1 from pg_publication_tables
    where pubname = 'supabase_realtime' and schemaname = 'public' and tablename = 'complaints'
  ) then
    alter publication supabase_realtime add table public.complaints;
  end if;

  if not exists (
    select 1 from pg_publication_tables
    where pubname = 'supabase_realtime' and schemaname = 'public' and tablename = 'complaint_timeline'
  ) then
    alter publication supabase_realtime add table public.complaint_timeline;
  end if;
end $$;
