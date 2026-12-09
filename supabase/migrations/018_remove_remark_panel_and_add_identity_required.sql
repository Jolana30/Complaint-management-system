-- Ambo University CMS - Remove remark_panel workflow branch & support identity_required decline
-- 1. Migrate any existing remark_panel rows safely to needs_confirmation before tightening check constraint.
update public.complaints
   set status = 'needs_confirmation'
 where status = 'remark_panel';

alter table public.complaints drop constraint if exists complaints_status_check;
alter table public.complaints add constraint complaints_status_check check (status in (
  'pending', 'assigned', 'in_progress', 'needs_confirmation',
  'dc_intake', 'gender_triaged', 'joint_docket', 'dc_hearing', 'sanction_recommended',
  'council_decided', 'academic_appeal', 'president_review', 'flagged_investigation',
  'escalated', 'committee_review', 'resolved', 'declined', 'withdrawn'
));

-- 2. Allow 'identity_required' as a non-punitive decline reason for sealed academic complaints
--    that cannot be resolved without knowing which individual student record to verify.
alter table public.complaints drop constraint if exists complaints_decline_type_check;
alter table public.complaints add constraint complaints_decline_type_check check (
  decline_reason_type is null
  or decline_reason_type in ('not_upheld', 'out_of_scope', 'insufficient_evidence', 'identity_required', 'false_complaint', 'suspected_false')
);

-- 3. Update RLS helper so teacher view matches AccessPolicy::TEACHER_STATUSES without remark_panel.
create or replace function public.cms_can_view_complaint(c public.complaints)
returns boolean
language sql
stable
set search_path = public
as $$
  select coalesce(
    c.student_uuid = auth.uid()
    or public.current_cms_role() = 'president'
    or (public.current_cms_role() = 'vpaa'
        and c.track <> 'disciplinary' and c.severity <> 'serious')
    or (public.current_cms_role() = 'hod'
        and c.track <> 'disciplinary' and c.severity <> 'serious'
        and c.handler_role = 'hod'
        and c.assigned_teacher_uuid is distinct from auth.uid())
    or (public.current_cms_role() = 'dc'
        and (c.track = 'disciplinary' or c.severity = 'serious'
             or c.status in ('dc_intake', 'joint_docket', 'dc_hearing', 'sanction_recommended',
                             'council_decided', 'escalated', 'committee_review', 'flagged_investigation')))
    or (public.current_cms_role() = 'gender'
        and (c.track = 'disciplinary' or c.severity = 'serious') and c.is_gender_related)
    or (public.current_cms_role() in ('teacher', 'hod')
        and c.assigned_teacher_uuid = auth.uid()
        and c.track <> 'disciplinary' and c.severity <> 'serious'
        and c.status in ('assigned', 'in_progress', 'needs_confirmation', 'academic_appeal', 'resolved')),
    false)
$$;
