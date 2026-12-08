-- Ambo University CMS - Ensure demo sysadmin profile exists in profiles for audit log FK integrity
insert into public.profiles (id, full_name, institutional_id, role, department, email, must_change_password)
values (
  '00000000-0000-4000-8000-000000000007',
  'Ato Kebede (ICT)',
  'ICT/0007/10',
  'sysadmin',
  'ICT Directorate',
  'ict.admin@ambo.edu.et',
  false
)
on conflict (id) do nothing;
