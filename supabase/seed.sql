-- Ambo University CMS - Canonical Seed Dataset (6 Institutional Roles + CMP-101..CMP-108)
-- These demo cases keep their old-style references, so they can be tracked only when signed in.
-- Cases created through the app get random references (AMB-XXXX-XXXX). See migration 009.

insert into public.profiles (id, full_name, institutional_id, role, department, email)
values
  ('00000000-0000-4000-8000-000000000001', 'Abebe Kebede', 'ugr/12345/16', 'student', 'Information Technology', 'abebe.k@student.ambo.edu.et'),
  ('00000000-0000-4000-8000-000000000002', 'Mr. Eyuel', 'FAC/4891/08', 'teacher', 'Information Technology', 'eyuel.t@staff.ambo.edu.et'),
  ('00000000-0000-4000-8000-000000000003', 'Dr. Gemechu', 'HOD/1022/02', 'hod', 'Information Technology', 'gemechu.d@staff.ambo.edu.et'),
  ('00000000-0000-4000-8000-000000000004', 'Sister Aster', 'DIR/5512/03', 'gender', 'Gender Directorate & Safe Harbor', 'gender.office@ambo.edu.et'),
  ('00000000-0000-4000-8000-000000000005', 'Dr. Daniel', 'UDC/7710/05', 'dc', 'Disciplinary Committee', 'discipline.chair@ambo.edu.et'),
  ('00000000-0000-4000-8000-000000000006', 'Prof. Bayisa', 'EXEC/0001/01', 'president', 'Office of the President & Academic Affairs', 'president@ambo.edu.et')
on conflict (id) do nothing;

insert into public.complaints (
  id, student_uuid, student_name, student_id, department, course, category,
  track, is_identity_sealed, severity, urgency, title, message, status,
  assigned_teacher_uuid, assigned_teacher, admin_remark, teacher_reply, decline_reason,
  committee_decision, submitted_date, incident_date, sla_due_at, appeal_deadline_at
) values
(
  'CMP-101', '00000000-0000-4000-8000-000000000001', 'Abebe Kebede', 'ugr/12345/16',
  'Information Technology', 'SAD', 'Assessment & Grading', 'academic', false, 'normal', 'high',
  'Unfair Grading on Mid-Exam Question 4',
  'My final answer was mathematically correct according to the reference slides, but points were deducted without explanation. I request an objective departmental re-evaluation.',
  'pending', null, null, null, null, null, null, '2026-10-12', '2026-10-12', now() + interval '72 hours', null
),
(
  'CMP-102', null, 'Seladin Bergecho', 'ugr/14298/16',
  'Information Technology', 'IP', 'Communication', 'academic', true, 'normal', 'medium',
  'Lab Project Submission Schedule Not Communicated',
  'The deadline for Project Milestone 2 was changed without prior notice in the lecture hall, affecting students commuting from distant campuses.',
  'in_progress', '00000000-0000-4000-8000-000000000002', 'Mr. Eyuel',
  'Assigned to Mr. Eyuel for clarification. Student identity is sealed for blind review.',
  null, null, null, '2026-10-08', '2026-10-08', now() + interval '48 hours', null
),
(
  'CMP-103', null, 'Adane Girma', 'ugr/11054/16',
  'Electrical and Computer Engineering', 'DSA', 'Attendance Policy', 'academic', false, 'normal', 'medium',
  'Irregular Attendance Records During Field Trip',
  'Students on an official university visit were marked absent for the Monday lab session.',
  'needs_confirmation', '00000000-0000-4000-8000-000000000002', 'Mr. Eyuel',
  'Please review official field permission slip.',
  'I have verified the departmental permission letter. Attendance records have been adjusted to Excused for all attendees.',
  null, null, '2026-10-05', '2026-10-05', now() + interval '24 hours', null
),
(
  'CMP-104', null, 'Degu Debebe', 'ugr/15670/16',
  'Computer Science', 'OS', 'Assessment & Grading', 'academic', false, 'normal', 'high',
  'Missing Lab Assessment Result in Portal',
  'My Lab Exam score of 15% was not submitted to the central database.',
  'resolved', null, 'Mr. Bekele',
  'HoD confirmed and endorsed revised grade slip to University Registrar.',
  'Lab score sheet was corrected and submitted to department registrar on Oct 03.',
  null, null, '2026-09-28', '2026-09-28', null, now() + interval '7 days'
),
(
  'CMP-105', null, 'Kenenisa Tola', 'ugr/16789/16',
  'Computer Science', 'OS', 'Severe Misconduct / Harassment', 'disciplinary', true, 'serious', 'critical',
  'Intimidation and Retaliatory Grading Threat',
  'Complainant reports direct threats of academic penalty after raising concerns regarding unauthorized textbook sales in class.',
  'joint_docket', null, null,
  'Gender Directorate and HoD escalated jointly to Disciplinary Committee & University Council.',
  null, null, null, '2026-10-14', '2026-10-14', now() + interval '48 hours', null
),
(
  'CMP-106', null, 'Tigist Alemu', 'ugr/18901/16',
  'Information Technology', 'SAD', 'Other', 'academic', false, 'normal', 'low',
  'Library Study Space Insufficient Heating',
  'Study cubicles in the engineering library branch lack functional power outlets and heating in the evening hours.',
  'declined', null, null, null, null,
  'Out of scope: Department complaint system handles teaching and learning processes. Routed to Campus Facilities Directorate.',
  null, '2026-10-15', '2026-10-15', null, now() + interval '7 days'
),
(
  'CMP-107', null, 'Chala Gutema', 'ugr/17551/16',
  'Information Technology', 'SAD', 'Assessment & Grading', 'academic', true, 'normal', 'high',
  'Disputed Midterm Exam Grading & Impasse',
  'Student and instructor could not agree on marking criteria for System Design Case Study. Student requested departmental review.',
  'needs_confirmation', '00000000-0000-4000-8000-000000000002', 'Mr. Eyuel',
  'Assigned to Mr. Eyuel under blind review; teacher reply awaits HoD review.',
  'I evaluated according to standard rubric; student argues alternate architecture is valid.',
  null, null, '2026-10-11', '2026-10-11', now() + interval '48 hours', null
),
(
  'CMP-108', null, 'Hawine Tolessa', 'ugr/19220/16',
  'Electrical and Computer Engineering', 'General', 'Severe Misconduct / Harassment', 'disciplinary', true, 'serious', 'critical',
  'Extortion and Sexual Coercion Allegation',
  'Complainant submitted documented voice notes and messages demonstrating coercion in exchange for passing grade in practical laboratory.',
  'sanction_recommended', null, null,
  'Disciplinary Committee hearing completed. Statutory penalty recommended: 1-Year Suspension & Academic Demotion. Transmitted to Council & President.',
  null, null,
  'Substantiated by majority vote. Formal evidence includes digital timestamps and witness confirmations.',
  '2026-10-01', '2026-10-01', now() + interval '48 hours', null
)
on conflict (id) do nothing;

update public.complaints
set
  is_gender_related = true,
  dc_recommended_penalty = coalesce(dc_recommended_penalty, '1-Year Suspension & Academic Demotion')
where id = 'CMP-108';

-- Seed initial genesis timeline rows
insert into public.complaint_timeline (complaint_id, actor_role, title, description, prev_hash, entry_hash)
select
  c.id,
  'system',
  'Seeded Dossier Snapshot',
  'Canonical case state initialized in Supabase registry.',
  repeat('0', 64),
  encode(digest(repeat('0', 64) || '|' || c.id || '|system|Seeded Dossier Snapshot', 'sha256'), 'hex')
from public.complaints c
where not exists (select 1 from public.complaint_timeline t where t.complaint_id = c.id);
