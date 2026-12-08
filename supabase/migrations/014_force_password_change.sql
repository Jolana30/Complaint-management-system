-- Ambo University CMS - Paper-distributed ID & temporary password login with forced change
--   * Everyone receives their paper alongside their institutional ID and temporary password.
--   * They sign in using that ID and temporary password.
--   * On first login (or after an administrator issues/resets a temporary password),
--     must_change_password is true, and the UI enforces a popup requiring them to set
--     a personal password (min length 8, >= 1 digit, >= 1 uppercase letter, >= 1 special char).

alter table public.profiles
  add column if not exists must_change_password boolean not null default true;

-- Accounts that already completed activation previously do not need a forced reset.
update public.profiles
  set must_change_password = false
  where activated_at is not null;
