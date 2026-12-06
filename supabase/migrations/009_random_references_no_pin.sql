-- Ambo University CMS - Random case references, no tracking PIN (decided 6 Dec 2026)
--   * New cases get a random reference such as AMB-7K3Q-X9PD (made in PHP:
--     ComplaintStateMachine::newReference). It is the only thing needed to track a case
--     without signing in, so the separate tracking PIN is dropped.
--   * References in order (CMP-101...) could be counted through; existing ones keep
--     working, but only for people signed in (endpoints/complaints/track.php).

alter table public.complaints drop column if exists tracking_pin;
drop sequence if exists public.complaint_id_seq;

-- Belt and braces: a new reference must be either an old CMP-number or the random format.
alter table public.complaints drop constraint if exists complaints_reference_format_check;
alter table public.complaints add constraint complaints_reference_format_check
  check (id ~ '^CMP-[0-9]+$' or id ~ '^AMB-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$');
