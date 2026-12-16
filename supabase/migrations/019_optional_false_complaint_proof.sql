-- Ambo University CMS - Make attached proof optional when marking a false complaint
-- Written facts (length >= 30) remain required; attached staff proof is optional.
alter table public.student_warnings
  alter column proof_attachment_id drop not null;
