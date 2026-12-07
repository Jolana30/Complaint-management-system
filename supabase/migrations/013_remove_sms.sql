-- Ambo University CMS - Remove SMS notifications and phone_e164 delivery (7 Dec 2026)
--
-- Notifications and activation codes now use Telegram and email (plus in-person
-- activation codes for non-sensitive roles). Historical 'sms' entries in
-- notification_outbox are preserved, while new rows only allow 'telegram' or 'email'.

begin;

alter table public.profiles drop column if exists notify_sms;
alter table public.profiles drop column if exists phone_e164;

alter table public.notification_outbox drop constraint if exists notification_outbox_channel_check;
alter table public.notification_outbox add constraint notification_outbox_channel_check
  check (channel in ('telegram', 'email')) not valid;

commit;
