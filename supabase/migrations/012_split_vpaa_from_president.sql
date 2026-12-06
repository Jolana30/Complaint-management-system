-- Ambo University CMS - The VPAA and the President stop sharing one account (6 Dec 2026)
--
-- Until now a single 'president' role did two different offices' work, and that put the
-- same person on both sides of two appeals:
--
--   * A complaint naming the department's own HoD is handled by the VPAA. The student's
--     appeal against that decision went back to the VPAA.
--   * The VPAA refuses a false-complaint warning appeal, the warning is confirmed, two
--     confirmed warnings open a student conduct case, the Committee sets a penalty, and
--     the student's appeal against that penalty went to the President - the same account
--     that refused the first appeal.
--
-- Splitting the role fixes the second. The first is fixed in PHP: where the VPAA handled a
-- case at first instance, the appeal against it goes up to the President instead
-- (ComplaintStateMachine::assertAppealIsHeardByAnotherOffice).
--
-- Who does what now:
--   vpaa      - academic: the HoD's job on a complaint naming the HoD, academic appeals,
--               and appeals against a false-complaint warning.
--   president - disciplinary: records the Council's resolution, issues the decree, sends a
--               case back for a new hearing, and decides student conduct appeals.

begin;

-- 1. The role itself
alter table public.profiles drop constraint if exists profiles_role_check;
alter table public.profiles add constraint profiles_role_check
  check (role in ('student', 'teacher', 'hod', 'gender', 'dc', 'vpaa', 'president', 'sysadmin'));

-- 2. An academic complaint handed to the VPAA now says so. The old value named the account,
--    not the office; nothing else about those complaints changes.
alter table public.complaints drop constraint if exists complaints_handler_role_check;
update public.complaints set handler_role = 'vpaa' where handler_role = 'president';
alter table public.complaints alter column handler_role set default 'hod';
alter table public.complaints add constraint complaints_handler_role_check
  check (handler_role in ('hod', 'vpaa'));

-- Role change requests in flight keep pointing at a role that exists.
update public.role_change_requests set from_role = 'vpaa' where from_role = 'president' and status = 'pending';

-- 3. Who may read what.
--    The VPAA is an academic authority, so they see the academic track, and the President
--    keeps sight of everything: they endorse decrees and hear the appeals that end a case.
--    The audit trail is left alone, as always: its hashes cover the role as written.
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

-- 4. The VPAA reads the staff directory and delivery log like the other offices.
drop policy if exists "profiles_self_select" on public.profiles;
create policy "profiles_self_select" on public.profiles
for select using (
  id = auth.uid()
  or public.current_cms_role() in ('hod', 'gender', 'dc', 'vpaa', 'president', 'sysadmin')
);

drop policy if exists "outbox_authorized_read" on public.notification_outbox;
create policy "outbox_authorized_read" on public.notification_outbox
for select using (
  recipient_uuid = auth.uid()
  or public.current_cms_role() in ('hod', 'gender', 'dc', 'vpaa', 'president')
);

-- 5. A warning and a conduct case are read by whoever can decide on them.
drop policy if exists "warnings_read" on public.student_warnings;
create policy "warnings_read" on public.student_warnings for select using (
  student_uuid = auth.uid() or public.current_cms_role() in ('dc', 'vpaa', 'president')
);

drop policy if exists "conduct_read" on public.student_conduct_cases;
create policy "conduct_read" on public.student_conduct_cases for select using (
  student_uuid = auth.uid() or public.current_cms_role() in ('dc', 'president')
);

commit;
