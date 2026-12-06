-- Ambo University CMS - University Council resolution before the Presidential decree
-- Decided by the team on 5 Dec 2026:
--   * ASDC investigates and recommends a penalty.
--   * The University Council reviews it and keeps, increases or decreases the penalty.
--     The Council has no login: the Office of the President records the resolution
--     from the signed minutes, which must be uploaded with it.
--   * The President then endorses the Council's final penalty in a decree.
--   * The teacher concerned is told the final decision only (never the case file).

-- 1. New status between the ASDC recommendation and the decree
alter table public.complaints drop constraint if exists complaints_status_check;
alter table public.complaints add constraint complaints_status_check check (status in (
  'pending', 'assigned', 'in_progress', 'needs_confirmation', 'remark_panel',
  'asdc_intake', 'gender_triaged', 'joint_docket', 'asdc_hearing', 'sanction_recommended',
  'council_decided',
  'academic_appeal', 'president_review', 'flagged_investigation',
  'escalated', 'committee_review', 'resolved', 'declined', 'withdrawn'
));

-- 2. ASDC's recommended penalty, kept as its own field so the Council's change is visible
alter table public.complaints add column if not exists asdc_recommended_penalty text;

-- 3. The Council resolution, copied from the signed minutes
alter table public.complaints add column if not exists council_meeting_date date;
alter table public.complaints add column if not exists council_resolution_ref text;
alter table public.complaints add column if not exists council_decision text;
alter table public.complaints add column if not exists council_final_penalty text;
alter table public.complaints add column if not exists council_reason text;
alter table public.complaints add column if not exists council_minutes_attachment_id uuid
  references public.complaint_attachments(id) on delete restrict;

-- 4. The penalty in force after the decree (the Council's, or the President's after an appeal)
alter table public.complaints add column if not exists final_penalty text;

alter table public.complaints drop constraint if exists complaints_council_decision_check;
alter table public.complaints add constraint complaints_council_decision_check
  check (council_decision is null or council_decision in ('kept', 'increased', 'decreased'));

-- A changed penalty must say why; a recorded resolution must carry its minutes.
alter table public.complaints drop constraint if exists complaints_council_complete_check;
alter table public.complaints add constraint complaints_council_complete_check check (
  council_decision is null
  or (council_meeting_date is not null
      and coalesce(council_resolution_ref, '') <> ''
      and coalesce(council_final_penalty, '') <> ''
      and council_minutes_attachment_id is not null
      and (council_decision = 'kept' or coalesce(council_reason, '') <> ''))
);

-- 5. Row-level security: ASDC keeps sight of the case while the Council decides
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
                             'council_decided', 'escalated', 'committee_review', 'flagged_investigation')))
    or (public.current_cms_role() = 'gender'
        and (c.track = 'misconduct' or c.severity = 'serious') and c.is_gender_related)
    or (public.current_cms_role() = 'teacher'
        and c.assigned_teacher_uuid = auth.uid()
        and c.track <> 'misconduct' and c.severity <> 'serious'
        and c.status in ('assigned', 'in_progress', 'needs_confirmation', 'remark_panel', 'academic_appeal', 'resolved')),
    false)
$$;
-- The teacher view (v_teacher_complaints) is unchanged on purpose: a teacher still never
-- sees a disciplinary case. They receive the final decision as a notification instead.
