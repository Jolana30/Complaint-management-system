-- Ambo University CMS - Keep our own person id separate from the login's id (6 Dec 2026)
--
-- profiles.id is what every complaint, timeline entry, warning and roster row points at.
-- Supabase Auth hands out its own id when a login is created, and will not take ours.
-- Tying the two together would mean rewriting every foreign key whenever a login is
-- re-created, so the login's id is recorded beside the profile instead.
--
-- A token presented to the API carries the login's id in its sub claim; AuthMiddleware
-- looks the person up by auth_user_id and reads their role from this table, never from
-- the token, because a person can edit their own metadata in Supabase.

alter table public.profiles add column if not exists auth_user_id uuid;
create unique index if not exists uq_profiles_auth_user_id on public.profiles(auth_user_id);
