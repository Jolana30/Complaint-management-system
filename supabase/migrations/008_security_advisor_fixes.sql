-- Ambo University CMS - Fixes from the Supabase security advisor (6 Dec 2026)
--   * v_teacher_complaints ran with its creator's rights, skipping row-level security.
--     It now runs as the person asking, so cms_can_view_complaint() applies too.
--   * Trigger and policy functions get a fixed search_path.
--   * current_cms_role() is no longer callable by signed-out visitors.
-- telegram_link_tokens and complaint_attachments keep RLS on with no policies on purpose:
-- only the PHP API (service connection) reads them.

alter view public.v_teacher_complaints set (security_invoker = on);
alter function public.prevent_timeline_mutation() set search_path = public;
alter function public.touch_updated_at() set search_path = public;
alter function public.admin_audit_log_is_append_only() set search_path = public;
alter function public.cms_can_view_complaint(public.complaints) set search_path = public;
revoke execute on function public.current_cms_role() from anon, public;
