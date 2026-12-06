-- Ambo University CMS - Initial PostgreSQL Schema for Supabase
-- Run via Supabase SQL Editor or Supabase CLI (`supabase db push`)

create extension if not exists pgcrypto;

-- 1. User Profiles (linked to auth.users in production; demo IDs supported in seed)
create table if not exists public.profiles (
  id uuid primary key,
  full_name text not null,
  institutional_id text not null,
  role text not null check (role in ('student', 'teacher', 'admin', 'gender', 'committee', 'president')),
  department text not null default 'Information Technology',
  email text,
  phone_e164 text,
  telegram_chat_id text,
  telegram_username text,
  notify_email boolean not null default true,
  notify_sms boolean not null default true,
  notify_telegram boolean not null default true,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);

create index if not exists idx_profiles_role on public.profiles(role);
create index if not exists idx_profiles_telegram_chat on public.profiles(telegram_chat_id);

-- 2. Complaints Registry
create table if not exists public.complaints (
  id text primary key,
  tracking_pin text not null,
  student_uuid uuid references public.profiles(id) on delete set null,
  student_name text not null,
  student_id text not null,
  department text not null,
  course text not null default 'General',
  category text not null default 'Assessment & Grading',
  track text not null check (track in ('academic', 'misconduct')) default 'academic',
  is_identity_sealed boolean not null default false,
  severity text not null check (severity in ('normal', 'serious')) default 'normal',
  urgency text not null check (urgency in ('low', 'medium', 'high', 'critical')) default 'medium',
  title text not null,
  message text not null,
  status text not null check (status in (
    'pending', 'assigned', 'in_progress', 'needs_confirmation', 'remark_panel',
    'gender_triaged', 'joint_docket', 'asdc_hearing', 'sanction_recommended',
    'academic_appeal', 'president_review', 'flagged_investigation',
    'escalated', 'committee_review', 'resolved', 'declined'
  )) default 'pending',
  assigned_teacher_uuid uuid references public.profiles(id) on delete set null,
  assigned_teacher text,
  admin_remark text,
  teacher_reply text,
  teacher_attachment text,
  decline_reason text,
  decline_reason_type text,
  committee_decision text,
  presidential_decree text,
  academic_determination text,
  attachment_name text,
  submitted_date date not null default current_date,
  incident_date date not null default current_date,
  sla_due_at timestamptz,
  appeal_deadline_at timestamptz,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);

create index if not exists idx_complaints_status on public.complaints(status);
create index if not exists idx_complaints_track on public.complaints(track);
create index if not exists idx_complaints_student_uuid on public.complaints(student_uuid);
create index if not exists idx_complaints_teacher_uuid on public.complaints(assigned_teacher_uuid);
create index if not exists idx_complaints_sla_due on public.complaints(sla_due_at) where status not in ('resolved', 'declined');

-- Sequence helper for CMP-XXX IDs
create sequence if not exists public.complaint_id_seq start with 109;

-- 3. Tamper-Evident Chronological Timeline
create table if not exists public.complaint_timeline (
  id bigserial primary key,
  complaint_id text not null references public.complaints(id) on delete cascade,
  actor_uuid uuid references public.profiles(id) on delete set null,
  actor_role text not null,
  title text not null,
  description text not null,
  prev_hash char(64) not null,
  entry_hash char(64) not null,
  created_at timestamptz not null default now()
);

create index if not exists idx_timeline_complaint on public.complaint_timeline(complaint_id, id);

create or replace function public.prevent_timeline_mutation()
returns trigger
language plpgsql
as $$
begin
  raise exception 'complaint_timeline is immutable (tamper-evident audit ledger)';
end;
$$;

drop trigger if exists trg_immutable_timeline on public.complaint_timeline;
create trigger trg_immutable_timeline
before update or delete on public.complaint_timeline
for each row execute function public.prevent_timeline_mutation();

-- 4. Private Evidence Attachments Metadata
create table if not exists public.complaint_attachments (
  id uuid primary key default gen_random_uuid(),
  complaint_id text not null references public.complaints(id) on delete cascade,
  uploader_uuid uuid references public.profiles(id) on delete set null,
  uploader_role text not null,
  storage_path text not null,
  original_filename text not null,
  mime_type text not null,
  size_bytes bigint not null check (size_bytes > 0 and size_bytes <= 5242880),
  created_at timestamptz not null default now()
);

create index if not exists idx_attachments_complaint on public.complaint_attachments(complaint_id);

-- 5. Multi-Channel Notification Outbox & Delivery Tracking
create table if not exists public.notification_outbox (
  id bigserial primary key,
  complaint_id text references public.complaints(id) on delete cascade,
  recipient_uuid uuid references public.profiles(id) on delete set null,
  channel text not null check (channel in ('telegram', 'email', 'sms')),
  event_type text not null,
  recipient_target_masked text not null,
  payload_json jsonb not null,
  status text not null check (status in ('pending', 'sent', 'delivered', 'failed', 'simulated')) default 'pending',
  provider_message_id text,
  error_message text,
  attempts integer not null default 0,
  created_at timestamptz not null default now(),
  sent_at timestamptz
);

create index if not exists idx_outbox_status on public.notification_outbox(status, created_at);
create index if not exists idx_outbox_complaint on public.notification_outbox(complaint_id, created_at desc);

-- 6. One-Time Deep-Link Tokens for Telegram Bot Binding
create table if not exists public.telegram_link_tokens (
  token text primary key,
  user_uuid uuid not null references public.profiles(id) on delete cascade,
  expires_at timestamptz not null,
  used_at timestamptz,
  created_at timestamptz not null default now()
);

-- Keep `updated_at` fresh on complaints & profiles
create or replace function public.touch_updated_at()
returns trigger
language plpgsql
as $$
begin
  new.updated_at = now();
  return new;
end;
$$;

drop trigger if exists trg_complaints_touch on public.complaints;
create trigger trg_complaints_touch
before update on public.complaints
for each row execute function public.touch_updated_at();

drop trigger if exists trg_profiles_touch on public.profiles;
create trigger trg_profiles_touch
before update on public.profiles
for each row execute function public.touch_updated_at();
