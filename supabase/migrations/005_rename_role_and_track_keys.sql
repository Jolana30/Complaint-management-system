-- Ambo University CMS - Rename misleading internal keys (decided 5 Dec 2026)
--   role  'admin'      -> 'hod'           ("admin" reads as superuser; it is the Head of Department)
--   role  'committee'  -> 'asdc'          (the Academic Staff Disciplinary Committee)
--   track 'misconduct' -> 'disciplinary'  (the track also holds false-accusation cases)
-- Earlier migrations are left as they were applied. The PHP code still accepts the
-- old role names on the way in (AuthMiddleware::normalizeRole), but never writes them.
-- 'admin' must never be reused: a future system-administrator role is 'sysadmin'.

begin;

-- 1. Roles
alter table public.profiles drop constraint if exists profiles_role_check;
update public.profiles set role = 'hod'  where role = 'admin';
update public.profiles set role = 'asdc' where role = 'committee';
alter table public.profiles add constraint profiles_role_check
  check (role in ('student', 'teacher', 'hod', 'gender', 'asdc', 'president'));

-- The audit trail is NOT relabelled. Each entry's hash covers its actor_role
-- (AuditLogger::computeEntryHash), so changing old entries would make the whole
-- record look tampered with. Old entries keep 'admin'/'committee'; screens and
-- reports translate them (AuthMiddleware::normalizeRole, app.js normalizeRole).

-- 2. Track
alter table public.complaints drop constraint if exists complaints_track_check;
update public.complaints set track = 'disciplinary' where track = 'misconduct';
alter table public.complaints alter column track set default 'academic';
alter table public.complaints add constraint complaints_track_check
  check (track in ('academic', 'disciplinary'));

-- 3. Row-level security with the new keys
drop policy if exists "profiles_self_select" on public.profiles;
create policy "profiles_self_select" on public.profiles
for select using (
  id = auth.uid()
  or public.current_cms_role() in ('hod', 'gender', 'asdc', 'president')
);

drop policy if exists "outbox_authorized_read" on public.notification_outbox;
create policy "outbox_authorized_read" on public.notification_outbox
for select using (
  recipient_uuid = auth.uid()
  or public.current_cms_role() in ('hod', 'gender', 'asdc', 'president')
);

create or replace function public.cms_can_view_complaint(c public.complaints)
returns boolean
language sql
stable
as $$
  select coalesce(
    c.student_uuid = auth.uid()
    or public.current_cms_role() = 'president'
    or (public.current_cms_role() = 'hod'
        and c.track <> 'disciplinary' and c.severity <> 'serious')
    or (public.current_cms_role() = 'asdc'
        and (c.track = 'disciplinary' or c.severity = 'serious'
             or c.status in ('asdc_intake', 'joint_docket', 'asdc_hearing', 'sanction_recommended',
                             'council_decided', 'escalated', 'committee_review', 'flagged_investigation')))
    or (public.current_cms_role() = 'gender'
        and (c.track = 'disciplinary' or c.severity = 'serious') and c.is_gender_related)
    or (public.current_cms_role() = 'teacher'
        and c.assigned_teacher_uuid = auth.uid()
        and c.track <> 'disciplinary' and c.severity <> 'serious'
        and c.status in ('assigned', 'in_progress', 'needs_confirmation', 'remark_panel', 'academic_appeal', 'resolved')),
    false)
$$;

-- 4. The teacher view: a teacher still never sees a disciplinary case
create or replace view public.v_teacher_complaints as
select
  c.id,
  case
    when c.is_identity_sealed or c.severity = 'serious' then 'Verified Enrolled Student'
    else c.student_name
  end as student_name,
  case
    when c.is_identity_sealed or c.severity = 'serious' then 'Hidden (sealed identity)'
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
from public.complaints c
where c.track <> 'disciplinary'
  and c.severity <> 'serious'
  and c.status in ('assigned', 'in_progress', 'needs_confirmation', 'remark_panel', 'academic_appeal', 'resolved')
  and c.assigned_teacher_uuid = auth.uid();

commit;
