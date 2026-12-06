-- Ambo University CMS - Route disciplinary complaints straight to ASDC
-- Decided by the team on 2 Dec 2026 (see the state-machine design doc):
--   * Disciplinary (misconduct) complaints go straight to the Disciplinary Committee (ASDC).
--   * The Gender Directorate is read-only, and only on cases marked gender-related.
--   * A teacher never sees a disciplinary case, even one that names them.
--   * The student names the teacher at filing; the teacher sees an academic case only
--     after the HoD has checked that name and sent it on (status 'assigned' onwards).
--   * A student may withdraw an academic complaint before it closes ('withdrawn').

-- 1. New intake status for ASDC
alter table public.complaints drop constraint if exists complaints_status_check;
alter table public.complaints add constraint complaints_status_check check (status in (
  'pending', 'assigned', 'in_progress', 'needs_confirmation', 'remark_panel',
  'asdc_intake', 'gender_triaged', 'joint_docket', 'asdc_hearing', 'sanction_recommended',
  'academic_appeal', 'president_review', 'flagged_investigation',
  'escalated', 'committee_review', 'resolved', 'declined', 'withdrawn'
));

-- 2. Gender-related flag: the only thing that gives the Gender Directorate access
alter table public.complaints add column if not exists is_gender_related boolean not null default false;

-- 3. Existing disciplinary cases still waiting at intake move to ASDC.
--    is_gender_related is NOT backfilled on purpose: ASDC should mark old cases by hand
--    rather than guess, so the Gender Directorate never sees more than it should.
update public.complaints
   set status = 'asdc_intake'
 where track = 'misconduct'
   and status in ('pending', 'gender_triaged', 'joint_docket');

-- 4. The teacher view never includes disciplinary cases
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
from public.complaints c
where c.track <> 'misconduct'
  and c.severity <> 'serious'
  and c.status in ('assigned', 'in_progress', 'needs_confirmation', 'remark_panel', 'academic_appeal', 'resolved')
  and c.assigned_teacher_uuid = auth.uid();  -- only the asking teacher's own cases, after HoD review


-- 5. Row-level security matches src/Security/AccessPolicy.php
create or replace function public.cms_can_view_complaint(c public.complaints)
returns boolean
language sql
stable
as $$
  select coalesce(
    c.student_uuid = auth.uid()
    or public.current_cms_role() = 'president'
    or (public.current_cms_role() = 'admin'
        and c.track <> 'misconduct' and c.severity <> 'serious')
    or (public.current_cms_role() = 'committee'
        and (c.track = 'misconduct' or c.severity = 'serious'
             or c.status in ('asdc_intake', 'joint_docket', 'asdc_hearing', 'sanction_recommended',
                             'escalated', 'committee_review', 'flagged_investigation')))
    or (public.current_cms_role() = 'gender'
        and (c.track = 'misconduct' or c.severity = 'serious') and c.is_gender_related)
    or (public.current_cms_role() = 'teacher'
        and c.assigned_teacher_uuid = auth.uid()
        and c.track <> 'misconduct' and c.severity <> 'serious'
        and c.status in ('assigned', 'in_progress', 'needs_confirmation', 'remark_panel', 'academic_appeal', 'resolved')),
    false)
$$;

drop policy if exists "complaints_student_own" on public.complaints;
create policy "complaints_student_own" on public.complaints
for select using (public.cms_can_view_complaint(complaints));

drop policy if exists "timeline_authorized_read" on public.complaint_timeline;
create policy "timeline_authorized_read" on public.complaint_timeline
for select using (
  exists (
    select 1 from public.complaints c
    where c.id = complaint_id
      and public.cms_can_view_complaint(c)
  )
);
