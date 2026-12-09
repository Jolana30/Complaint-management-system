-- Ambo University CMS - Related-case linking (Primary Case + Linked Companion Cases)
-- Allows authorized triage staff (HoD/VPAA on academic, DC on disciplinary) to link
-- matching complaints filed by different students under one Primary Case without exposing
-- complainants' identities to each other or to teachers.

alter table public.complaints
  add column if not exists parent_case_id text references public.complaints(id) on delete set null;

alter table public.complaints
  drop constraint if exists complaints_no_self_parent;

alter table public.complaints
  add constraint complaints_no_self_parent
  check (parent_case_id is null or parent_case_id <> id);

create index if not exists idx_complaints_parent_case
  on public.complaints(parent_case_id)
  where parent_case_id is not null;
