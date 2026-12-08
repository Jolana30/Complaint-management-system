-- Ambo University CMS - Store temporary password preview only while must_change_password is true.
-- Cleared to NULL as soon as the user signs in and sets their own personal password.
alter table public.profiles
  add column if not exists temp_password text;
