-- Ambo University CMS - Disciplinary Committee for staff and students; warnings for false complaints
-- Decided by the team on 6 Dec 2026:
--   * ASDC becomes the Disciplinary Committee ('dc'): it now handles staff AND students.
--     Role 'asdc' -> 'dc'; statuses asdc_intake/asdc_hearing -> dc_intake/dc_hearing.
--   * Nobody handles a complaint that names them. A complaint naming the department's own
--     HoD is handled by the VPAA (the 'president' account) instead of the HoD.
--   * Every decline states the facts it rests on. "False complaint" is a separate decision
--     that also needs attached proof, and gives the student a warning.
--   * A warning counts only once confirmed: the 7-day appeal (to the VPAA) ran out or was
--     refused. It stops counting one academic year after confirmation but is never deleted.
--   * Two active warnings open a student conduct case for the Disciplinary Committee, which
--     records the penalty and the rule it rests on; the student may appeal to the President.
--   * The President receives the case only after the Council decides, and may send it back
--     for a new hearing with a reason from a list or 'other' in their own words. The Committee
--     then has 48 hours to set the new hearing date; that date becomes the deadline. Counted.
-- Audit-trail entries are not rewritten: their hashes cover the text and role as written.

begin;

-- 1. Role asdc -> dc
alter table public.profiles drop constraint if exists profiles_role_check;
update public.profiles set role = 'dc' where role in ('asdc', 'committee');
alter table public.profiles add constraint profiles_role_check
  check (role in ('student', 'teacher', 'hod', 'gender', 'dc', 'president', 'sysadmin'));
update public.role_change_requests set from_role = 'dc' where from_role = 'asdc';
update public.role_change_requests set to_role = 'dc' where to_role = 'asdc';

-- 2. Statuses and column
alter table public.complaints drop constraint if exists complaints_status_check;
update public.complaints set status = 'dc_intake' where status = 'asdc_intake';
update public.complaints set status = 'dc_hearing' where status = 'asdc_hearing';
alter table public.complaints add constraint complaints_status_check check (status in (
  'pending', 'assigned', 'in_progress', 'needs_confirmation', 'remark_panel',
  'dc_intake', 'gender_triaged', 'joint_docket', 'dc_hearing', 'sanction_recommended',
  'council_decided', 'academic_appeal', 'president_review', 'flagged_investigation',
  'escalated', 'committee_review', 'resolved', 'declined', 'withdrawn'
));
alter table public.complaints rename column asdc_recommended_penalty to dc_recommended_penalty;

-- 3. Who handles an academic complaint, and remands
alter table public.complaints add column if not exists handler_role text not null default 'hod';
alter table public.complaints drop constraint if exists complaints_handler_role_check;
alter table public.complaints add constraint complaints_handler_role_check check (handler_role in ('hod', 'president'));
alter table public.complaints add column if not exists remand_count integer not null default 0;
-- Why the President sent a case back (a reason from the list, or 'other' with their own words),
-- and the hearing date, which becomes the deadline once set.
alter table public.complaints add column if not exists remand_reason_code text;
alter table public.complaints add column if not exists remand_reason_text text;
alter table public.complaints drop constraint if exists complaints_remand_reason_check;
alter table public.complaints add constraint complaints_remand_reason_check check (
  remand_reason_code is null
  or (remand_reason_code in ('not_heard', 'evidence_missed', 'new_evidence', 'penalty_mismatch', 'procedure_breach', 'other')
      and (remand_reason_code <> 'other' or length(coalesce(remand_reason_text, '')) >= 20))
);
alter table public.complaints add column if not exists hearing_date date;
-- Decline types. Any older free-form value becomes 'not_upheld' (the reason text is kept).
alter table public.complaints drop constraint if exists complaints_decline_type_check;
update public.complaints set decline_reason_type = 'not_upheld'
 where decline_reason_type is not null
   and decline_reason_type not in ('not_upheld', 'out_of_scope', 'insufficient_evidence', 'false_complaint', 'suspected_false');
alter table public.complaints add constraint complaints_decline_type_check check (
  decline_reason_type is null
  or decline_reason_type in ('not_upheld', 'out_of_scope', 'insufficient_evidence', 'false_complaint', 'suspected_false')
);

-- 4. Warnings for false complaints (kept forever; "active" is computed from expires_at)
create table if not exists public.student_warnings (
  id uuid primary key default gen_random_uuid(),
  student_uuid uuid not null references public.profiles(id) on delete restrict,
  complaint_id text not null unique references public.complaints(id) on delete restrict,
  facts text not null check (length(facts) >= 30),
  proof_attachment_id uuid not null references public.complaint_attachments(id) on delete restrict,
  issued_by uuid references public.profiles(id) on delete set null,
  issued_at timestamptz not null default now(),
  appeal_deadline_at timestamptz not null,
  status text not null default 'pending_appeal'
    check (status in ('pending_appeal', 'under_appeal', 'confirmed', 'overturned')),
  decided_by uuid references public.profiles(id) on delete set null,
  confirmed_at timestamptz,
  expires_at timestamptz,
  check (status <> 'confirmed' or (confirmed_at is not null and expires_at is not null))
);
create index if not exists idx_student_warnings_student on public.student_warnings(student_uuid, status);

-- 5. Student conduct cases: the Disciplinary Committee decides the penalty
create table if not exists public.student_conduct_cases (
  id uuid primary key default gen_random_uuid(),
  student_uuid uuid not null references public.profiles(id) on delete restrict,
  warning_ids uuid[] not null,
  status text not null default 'open'
    check (status in ('open', 'decided', 'appealed', 'upheld', 'changed', 'overturned')),
  opened_at timestamptz not null default now(),
  penalty text,
  legal_basis text,
  decided_by uuid references public.profiles(id) on delete set null,
  decided_at timestamptz,
  appeal_deadline_at timestamptz,
  appeal_grounds text,
  appeal_decision text,
  appeal_decided_by uuid references public.profiles(id) on delete set null,
  appeal_decided_at timestamptz,
  check (status = 'open' or (penalty is not null and legal_basis is not null))
);
create unique index if not exists uq_one_open_conduct_case
  on public.student_conduct_cases(student_uuid) where status in ('open', 'decided', 'appealed');

alter table public.student_warnings enable row level security;
alter table public.student_conduct_cases enable row level security;

drop policy if exists "warnings_read" on public.student_warnings;
create policy "warnings_read" on public.student_warnings for select using (
  student_uuid = auth.uid() or public.current_cms_role() in ('dc', 'president')
);
drop policy if exists "conduct_read" on public.student_conduct_cases;
create policy "conduct_read" on public.student_conduct_cases for select using (
  student_uuid = auth.uid() or public.current_cms_role() in ('dc', 'president')
);

-- 6. Row-level security with the new keys and the step-aside rule
drop policy if exists "profiles_self_select" on public.profiles;
create policy "profiles_self_select" on public.profiles
for select using (
  id = auth.uid()
  or public.current_cms_role() in ('hod', 'gender', 'dc', 'president', 'sysadmin')
);

drop policy if exists "outbox_authorized_read" on public.notification_outbox;
create policy "outbox_authorized_read" on public.notification_outbox
for select using (
  recipient_uuid = auth.uid()
  or public.current_cms_role() in ('hod', 'gender', 'dc', 'president')
);

create or replace function public.cms_can_view_complaint(c public.complaints)
returns boolean
language sql
stable
as $$
  select coalesce(
    c.student_uuid = auth.uid()
    or public.current_cms_role() = 'president'
    -- The HoD handles academic cases, except one handed to the VPAA because it names them.
    -- An HoD who is the named teacher sees it as the teacher does (below).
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
        and c.status in ('assigned', 'in_progress', 'needs_confirmation', 'remark_panel', 'academic_appeal', 'resolved')),
    false)
$$;

commit;
