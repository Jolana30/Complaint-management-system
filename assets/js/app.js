(function () {
  'use strict';

  const STORAGE_KEYS = {
    THEME: 'ambo_cms_theme',
    USER: 'ambo_cms_user',
    COMPLAINTS: 'ambo_cms_complaints',
    CONDUCT_CASES: 'ambo_cms_conduct_cases',
    WARNINGS: 'ambo_cms_student_warnings',
    DATA_VERSION: 'ambo_cms_data_version',
    DATA_SOURCE: 'ambo_cms_data_source',
    TEACHER_NOTICES: 'ambo_cms_teacher_notices',
    SESSION: 'ambo_cms_session',
  };

  // Bump when the demo records change shape, so browsers drop their old copy.
  const DATA_VERSION = '2026-12-17-teacher-notice-board';

  function isoDateOffset(days) {
    return new Date(Date.now() + days * 86400000).toISOString().split('T')[0];
  }
  function minHearingDate() {
    return isoDateOffset(2);
  }

  // Teachers per course. A course can have more than one teacher, so the student
  // names the teacher concerned when filing and the HoD checks the name in triage.
  const COURSE_TEACHERS = {
    'SAD': ['Mr. Eyuel'],
    'IP': ['Mr. Eyuel', 'Mrs. Hana'],
    'DSA': ['Mr. Eyuel', 'Dr. Worku'],
    'FDBS': ['Mrs. Hana'],
    'OS': ['Mr. Bekele'],
    'Discrete Maths': ['Dr. Worku'],
    'Other': []
  };
  const ALL_TEACHERS = ['Mr. Eyuel', 'Mr. Bekele', 'Mrs. Hana', 'Dr. Worku'];

  // Categories that always go to the disciplinary track (straight to Disciplinary Committee).
  const MISCONDUCT_CATEGORIES = ['Severe Misconduct / Harassment', 'Sexual Harassment / Gender-Based'];
  const GENDER_CATEGORY = 'Sexual Harassment / Gender-Based';

  // Statuses at which the named teacher sees an academic case (after HoD review).
  const TEACHER_STATUSES = ['assigned', 'in_progress', 'needs_confirmation', 'academic_appeal', 'resolved'];
  const COMMITTEE_STATUSES = ['dc_intake', 'joint_docket', 'dc_hearing', 'sanction_recommended', 'council_decided', 'escalated', 'committee_review', 'flagged_investigation'];
  const FINAL_STATUSES = ['resolved', 'declined', 'withdrawn'];

  const DEFAULT_COMPLAINTS = [
    {
      id: 'CMP-101',
      studentName: 'Abebe Kebede',
      studentId: 'ugr/12345/16',
      department: 'Information Technology',
      course: 'SAD',
      category: 'Assessment & Grading',
      track: 'academic',
      isIdentitySealed: false,
      severity: 'normal',
      urgency: 'high',
      title: 'Unfair Grading on Mid-Exam Question 4',
      message: 'My final answer was mathematically correct according to the reference slides, but points were deducted without explanation. I request an objective departmental re-evaluation.',
      status: 'pending',
      assignedTeacher: 'Mr. Eyuel',
      adminRemark: null,
      teacherReply: null,
      declineReason: null,
      submittedDate: '2026-10-12',
      timeline: [
        { time: '2026-10-12 09:30', title: 'Submitted', text: 'Complaint filed by student Abebe Kebede under Academic Track. Teacher named by the student: Mr. Eyuel.' },
        { time: '2026-10-12 09:31', title: 'Pending Department Review', text: 'Awaiting triage and assignment by Department Head Dr. Gemechu.' }
      ]
    },
    {
      id: 'CMP-102',
      studentName: 'Seladin Bergecho',
      studentId: 'ugr/14298/16',
      department: 'Information Technology',
      course: 'IP',
      category: 'Communication',
      track: 'academic',
      isIdentitySealed: true,
      severity: 'normal',
      urgency: 'medium',
      title: 'Lab Project Submission Schedule Not Communicated',
      message: 'The deadline for Project Milestone 2 was changed without prior notice in the lecture hall, affecting students commuting from distant campuses.',
      status: 'in_progress',
      assignedTeacher: 'Mr. Eyuel',
      adminRemark: 'Assigned to Mr. Eyuel for clarification. Student identity is sealed for blind review.',
      teacherReply: null,
      declineReason: null,
      submittedDate: '2026-10-08',
      timeline: [
        { time: '2026-10-08 14:15', title: 'Submitted', text: 'Complaint filed under Sealed Complainant Identity.' },
        { time: '2026-10-09 10:00', title: 'Assigned (Blind Review)', text: 'Department Head assigned to Mr. Eyuel with identity masked.' },
        { time: '2026-10-09 11:20', title: 'Under Review', text: 'Teacher reviewing laboratory timetable records.' }
      ]
    },
    {
      id: 'CMP-103',
      studentName: 'Adane Girma',
      studentId: 'ugr/11054/16',
      department: 'Electrical and Computer Engineering',
      course: 'DSA',
      category: 'Attendance Policy',
      track: 'academic',
      isIdentitySealed: false,
      severity: 'normal',
      urgency: 'medium',
      title: 'Irregular Attendance Records During Field Trip',
      message: 'Students on an official university visit were marked absent for the Monday lab session.',
      status: 'needs_confirmation',
      assignedTeacher: 'Mr. Eyuel',
      adminRemark: 'Please review official field permission slip.',
      teacherReply: 'I have verified the departmental permission letter. Attendance records have been adjusted to Excused for all attendees.',
      teacherAttachment: 'attendance-register-and-permission-letter.pdf',
      declineReason: null,
      submittedDate: '2026-10-05',
      timeline: [
        { time: '2026-10-05 11:00', title: 'Submitted', text: 'Complaint filed by Adane Girma.' },
        { time: '2026-10-06 09:40', title: 'Assigned', text: 'Assigned to course teacher Mr. Eyuel.' },
        { time: '2026-10-10 16:20', title: 'Proposed Fix Submitted', text: 'Teacher drafted resolution; sent to HoD for final endorsement to Registrar.' }
      ]
    },
    {
      id: 'CMP-104',
      studentName: 'Abebe Kebede',
      studentId: 'ugr/12345/16',
      department: 'Computer Science',
      course: 'OS',
      category: 'Assessment & Grading',
      track: 'academic',
      isIdentitySealed: false,
      severity: 'normal',
      urgency: 'high',
      title: 'Missing Lab Assessment Result in Portal',
      message: 'My Lab Exam score of 15% was not submitted to the central database.',
      status: 'resolved',
      assignedTeacher: 'Mr. Bekele',
      adminRemark: 'HoD confirmed and endorsed revised grade slip to University Registrar.',
      teacherReply: 'Lab score sheet was corrected and submitted to department registrar on Oct 03.',
      declineReason: null,
      submittedDate: '2026-09-28',
      timeline: [
        { time: '2026-09-28 10:00', title: 'Submitted', text: 'Complaint filed.' },
        { time: '2026-09-29 11:30', title: 'Assigned', text: 'Assigned to Mr. Bekele.' },
        { time: '2026-10-03 14:00', title: 'Correction Verified', text: 'Teacher verified mark sheets.' },
        { time: '2026-10-04 09:15', title: 'Endorsed & Resolved', text: 'HoD signed grade amendment; Registrar updated student ledger. Case resolved.' }
      ]
    },
    {
      id: 'CMP-105',
      studentName: 'Kenenisa Tola',
      studentId: 'ugr/16789/16',
      department: 'Computer Science',
      course: 'OS',
      category: 'Severe Misconduct / Harassment',
      track: 'disciplinary',
      isIdentitySealed: true,
      severity: 'serious',
      urgency: 'critical',
      title: 'Intimidation and Retaliatory Grading Threat',
      message: 'Complainant reports direct threats of academic penalty after raising concerns regarding unauthorized textbook sales in class.',
      status: 'dc_hearing',
      isGenderRelated: false,
      assignedTeacher: 'Mr. Bekele',
      hearingDate: isoDateOffset(4),
      adminRemark: "Disciplinary Committee hearing scheduled. Redacted in-person hearing notice posted on the teacher's Notice Board.",
      teacherReply: null,
      declineReason: null,
      submittedDate: '2026-10-14',
      timeline: [
        { time: '2026-10-14 11:20', title: 'Submitted (Sealed)', text: 'Disciplinary complaint filed under Sealed Identity.' },
        { time: '2026-10-14 11:21', title: 'Received by Disciplinary Committee', text: 'Routed directly to the Disciplinary Committee. The course teacher is not informed.' },
        { time: '2026-10-16 10:00', title: 'Disciplinary Committee Hearing Scheduled', text: 'The Disciplinary Committee scheduled a hearing.' }
      ]
    },
    {
      id: 'CMP-106',
      studentName: 'Abebe Kebede',
      studentId: 'ugr/12345/16',
      department: 'Information Technology',
      course: 'SAD',
      category: 'Other',
      track: 'academic',
      isIdentitySealed: false,
      severity: 'normal',
      urgency: 'low',
      title: 'Library Study Space Insufficient Heating',
      message: 'Study cubicles in the engineering library branch lack functional power outlets and heating in the evening hours.',
      status: 'declined',
      assignedTeacher: null,
      adminRemark: null,
      teacherReply: null,
      declineReason: 'Out of scope: Department complaint system handles teaching and learning processes. Routed to Campus Facilities Directorate.',
      submittedDate: '2026-10-15',
      timeline: [
        { time: '2026-10-15 08:45', title: 'Submitted', text: 'Complaint filed.' },
        { time: '2026-10-15 11:30', title: 'Declined by HoD', text: 'Declined as out-of-scope non-teaching facility issue; routed to Campus Facilities Directorate.' }
      ]
    },
    {
      id: 'CMP-107',
      studentName: 'Chala Gutema',
      studentId: 'ugr/17551/16',
      department: 'Information Technology',
      course: 'SAD',
      category: 'Assessment & Grading',
      track: 'academic',
      isIdentitySealed: true,
      severity: 'normal',
      urgency: 'high',
      title: 'Disputed Midterm Exam Grading & Impasse',
      message: 'Student and instructor could not agree on marking criteria for System Design Case Study. Student requested departmental review.',
      status: 'needs_confirmation',
      assignedTeacher: 'Mr. Eyuel',
      adminRemark: 'Assigned to Mr. Eyuel under blind review; teacher reply awaits HoD review.',
      teacherReply: 'I evaluated according to standard rubric; student argues alternate architecture is valid.',
      declineReason: null,
      submittedDate: '2026-10-11',
      timeline: [
        { time: '2026-10-11 10:15', title: 'Submitted', text: 'Academic complaint submitted with Sealed Identity.' },
        { time: '2026-10-12 11:00', title: 'Assigned (Blind Review)', text: 'Department Head assigned to Mr. Eyuel with identity masked.' },
        { time: '2026-10-13 14:30', title: 'Proposed Resolution Submitted to HoD', text: 'Instructor maintained original mark and submitted explanation for HoD decision.' }
      ]
    },
    {
      id: 'CMP-108',
      studentName: 'Hawine Tolessa',
      studentId: 'ugr/19220/16',
      department: 'Electrical and Computer Engineering',
      course: 'General',
      category: 'Sexual Harassment / Gender-Based',
      track: 'disciplinary',
      isGenderRelated: true,
      isIdentitySealed: true,
      severity: 'serious',
      urgency: 'critical',
      title: 'Extortion and Sexual Coercion Allegation',
      message: 'Complainant submitted documented voice notes and messages demonstrating coercion in exchange for passing grade in practical laboratory.',
      status: 'sanction_recommended',
      assignedTeacher: 'Mr. Bekele',
      dcRecommendedPenalty: '1-Year Suspension & Academic Demotion',
      adminRemark: 'Disciplinary Committee hearing completed. Recommended penalty: 1-Year Suspension & Academic Demotion. Sent to the University Council.',
      teacherReply: null,
      committeeDecision: 'Substantiated by majority vote. Formal evidence includes digital timestamps and witness confirmations.',
      declineReason: null,
      submittedDate: '2026-10-01',
      timeline: [
        { time: '2026-10-01 16:00', title: 'Received by Disciplinary Committee', text: 'Gender-related disciplinary complaint routed directly to Disciplinary Committee; identity sealed. The Gender Directorate can follow the case (read-only).' },
        { time: '2026-10-05 14:00', title: 'Disciplinary Committee Hearing', text: 'Disciplinary Committee conducted formal inquiry and evaluated respondent defense.' },
        { time: '2026-10-12 11:30', title: 'Disciplinary Committee Penalty Recommended to the University Council', text: 'Finding: "Substantiated". Recommended penalty: "1-Year Suspension & Academic Demotion".' }
      ]
    },
    {
      // Names the department's own Head, so the VPAA handles it in the Head's place.
      id: 'CMP-109',
      studentName: 'Lensa Bekele',
      studentId: 'ugr/20511/16',
      department: 'Information Technology',
      course: 'FDBS',
      category: 'Assessment & Grading',
      track: 'academic',
      isIdentitySealed: false,
      severity: 'normal',
      urgency: 'medium',
      title: 'Lab Assessment Marks Not Recorded',
      message: 'My lab assessment for section B was submitted on time but the mark is missing from the published results. I have the submission receipt.',
      status: 'pending',
      assignedTeacher: 'Dr. Gemechu',
      handlerRole: 'vpaa',
      adminRemark: null,
      teacherReply: null,
      declineReason: null,
      submittedDate: '2026-12-04',
      timeline: [
        { time: '2026-12-04 10:05', title: 'Submitted', text: 'Complaint filed under Academic Track. Teacher named by the student: Dr. Gemechu.' },
        { time: '2026-12-04 10:06', title: 'Sent to the VPAA', text: "The teacher named is this department's Head, so the VPAA handles the complaint in the Head's place." }
      ]
    },
    {
      id: 'AMB-7K3Q-X9PD',
      studentName: 'Seladin Bergecho',
      studentId: 'ugr/14298/16',
      department: 'Information Technology',
      course: 'IP',
      category: 'Assessment & Grading',
      track: 'academic',
      isIdentitySealed: false,
      severity: 'normal',
      urgency: 'medium',
      title: 'Midterm Question 3 Marking Review',
      message: 'My written solution for Question 3 matches the rubric steps shown in class, but 0 points were recorded on the midterm sheet.',
      status: 'assigned',
      assignedTeacher: 'Mr. Eyuel',
      handlerRole: 'hod',
      adminRemark: 'Assigned to Mr. Eyuel for script re-check and response within 72 hours.',
      teacherReply: null,
      declineReason: null,
      submittedDate: '2026-12-06',
      timeline: [
        { time: '2026-12-06 09:15', title: 'Complaint Submitted', text: 'Complaint registered under Academic Track. Teacher named by the student: Mr. Eyuel.' },
        { time: '2026-12-06 11:40', title: 'Assigned to Instructor', text: 'Dr. Gemechu assigned the complaint to Mr. Eyuel for review.' }
      ]
    },
    {
      id: 'CMP-110',
      studentName: 'Bontu Tadesse',
      studentId: 'ugr/18102/16',
      department: 'Information Technology',
      course: 'SAD',
      category: 'Assessment & Grading',
      track: 'academic',
      isIdentitySealed: true,
      severity: 'normal',
      urgency: 'high',
      title: 'Mid-Exam Question 4 Answer Key Mismatch',
      message: 'Question 4 on the SAD midterm was graded against an outdated formula even though the lecture slide showed the alternate method.',
      status: 'pending',
      assignedTeacher: 'Mr. Eyuel',
      handlerRole: 'hod',
      parentCaseId: null,
      adminRemark: null,
      teacherReply: null,
      declineReason: null,
      submittedDate: '2026-12-07',
      timeline: [
        { time: '2026-12-07 10:15', title: 'Submitted', text: 'Complaint filed under Academic Track with Sealed Identity. Teacher named by the student: Mr. Eyuel.' },
        { time: '2026-12-07 10:16', title: 'Pending Department Review', text: 'Awaiting triage and assignment by Department Head Dr. Gemechu.' }
      ]
    },
    {
      id: 'CMP-111',
      studentName: 'Dawit Bekele',
      studentId: 'ugr/19842/16',
      department: 'Information Technology',
      course: 'SAD',
      category: 'Severe Misconduct / Harassment',
      track: 'disciplinary',
      isIdentitySealed: true,
      severity: 'serious',
      urgency: 'critical',
      title: 'Coercion Allegation During Practical Evaluation',
      message: 'Complainant submitted audio and chat evidence alleging threats of grade deduction unless private demands were met.',
      status: 'dc_hearing',
      isGenderRelated: false,
      assignedTeacher: 'Mr. Eyuel',
      hearingDate: isoDateOffset(4),
      remandCount: 0,
      adminRemark: `Disciplinary Committee hearing scheduled for ${isoDateOffset(4)}. Redacted in-person hearing notice posted on the teacher's Notice Board.`,
      teacherReply: null,
      declineReason: null,
      submittedDate: isoDateOffset(-3),
      timeline: [
        { time: '2026-12-14 10:10', title: 'Submitted (Sealed)', text: 'Disciplinary complaint filed under Sealed Identity.' },
        { time: '2026-12-14 10:11', title: 'Received by Disciplinary Committee', text: 'Routed directly to the Disciplinary Committee. Hidden from teacher during intake.' },
        { time: '2026-12-15 09:30', title: 'Disciplinary Committee Hearing Scheduled', text: `In-person hearing scheduled for ${isoDateOffset(4)} (48-hour minimum notice). Redacted hearing notice sent to the teacher.` }
      ]
    }
  ];

  function getComplaints() {
    if (isSignedIn()) {
      if (localStorage.getItem(STORAGE_KEYS.DATA_SOURCE) !== 'api') {
        return [];
      }
      try {
        const rawApi = localStorage.getItem(STORAGE_KEYS.COMPLAINTS);
        return rawApi ? JSON.parse(rawApi) : [];
      } catch (e) {
        return [];
      }
    }
    if (localStorage.getItem(STORAGE_KEYS.DATA_VERSION) !== DATA_VERSION) {
      localStorage.removeItem(STORAGE_KEYS.COMPLAINTS);
      localStorage.removeItem(STORAGE_KEYS.CONDUCT_CASES);
      localStorage.removeItem(STORAGE_KEYS.WARNINGS);
      localStorage.removeItem('ambo_cms_roster'); // demo course list is re-seeded with the new shape
      localStorage.setItem(STORAGE_KEYS.DATA_VERSION, DATA_VERSION);
    }
    const raw = localStorage.getItem(STORAGE_KEYS.COMPLAINTS);
    if (!raw) {
      localStorage.setItem(STORAGE_KEYS.COMPLAINTS, JSON.stringify(DEFAULT_COMPLAINTS));
      return DEFAULT_COMPLAINTS;
    }
    try {
      return JSON.parse(raw);
    } catch (e) {
      return DEFAULT_COMPLAINTS;
    }
  }

  function saveComplaints(complaints) {
    localStorage.setItem(STORAGE_KEYS.COMPLAINTS, JSON.stringify(complaints));
  }

  function normalizeTimelineEntry(t) {
    if (!t || typeof t !== 'object') return { time: '', title: '', text: '' };
    const rawTime = String(t.time || t.created_at || '');
    return {
      time: rawTime.replace('T', ' ').substring(0, 16),
      title: String(t.title || ''),
      text: String(t.text || t.description || ''),
      actorRole: t.actorRole || t.actor_role || '',
    };
  }

  function normalizeServerComplaint(row) {
    if (!row || typeof row !== 'object') return null;
    if (row.studentName !== undefined && row.student_name === undefined) return row;
    const isSealed = !!(row.is_identity_sealed || row.isIdentitySealed);
    const hasCouncil = !!(row.council_resolution_ref || row.council_decision || row.council_final_penalty);
    const council = hasCouncil ? {
      meetingDate: row.council_meeting_date || '',
      resolutionRef: row.council_resolution_ref || '',
      decision: row.council_decision || 'kept',
      dcPenalty: row.dc_recommended_penalty || '',
      finalPenalty: row.council_final_penalty || '',
      reason: row.council_reason || null,
      minutesAttachmentId: row.council_minutes_attachment_id || null,
    } : (row.council || null);

    return {
      id: String(row.id || ''),
      studentUuid: row.student_uuid || null,
      studentName: row.student_name || 'Student',
      studentId: row.student_id || '',
      department: row.department || 'Information Technology',
      course: row.course || 'General',
      category: row.category || 'Assessment & Grading',
      track: row.track || (row.severity === 'serious' ? 'disciplinary' : 'academic'),
      isGenderRelated: !!(row.is_gender_related && row.is_gender_related !== 'f' && row.is_gender_related !== 'false'),
      isIdentitySealed: isSealed,
      isAnonymous: isSealed,
      severity: row.severity || 'normal',
      urgency: row.urgency || 'medium',
      title: row.title || '',
      message: row.message || '',
      status: row.status || 'pending',
      assignedTeacher: row.assigned_teacher || null,
      assignedTeacherUuid: row.assigned_teacher_uuid || null,
      handlerRole: row.handler_role || 'hod',
      adminRemark: row.admin_remark || null,
      teacherReply: row.teacher_reply || null,
      teacherAttachment: row.teacher_attachment || null,
      declineReason: row.decline_reason || null,
      declineReasonType: row.decline_reason_type || null,
      committeeDecision: row.committee_decision || null,
      dcRecommendedPenalty: row.dc_recommended_penalty || null,
      presidentialDecree: row.presidential_decree || null,
      finalPenalty: row.final_penalty || null,
      academicDetermination: row.academic_determination || null,
      submittedDate: row.submitted_date || '',
      incidentDate: row.incident_date || row.submitted_date || '',
      attachmentName: row.attachment_name || null,
      slaDueAt: row.sla_due_at || null,
      appealDeadlineAt: row.appeal_deadline_at || null,
      hearingDate: row.hearing_date || null,
      remandCount: Number(row.remand_count || 0),
      remandReason: row.remand_reason_code ? { code: row.remand_reason_code, text: row.remand_reason_text || null } : null,
      parentCaseId: row.parent_case_id || null,
      council,
      timeline: Array.isArray(row.timeline) ? row.timeline.map(normalizeTimelineEntry) : [],
      attachments: Array.isArray(row.attachments) ? row.attachments : [],
      linkedCases: Array.isArray(row.linked_cases) ? row.linked_cases.map(normalizeServerComplaint) : null,
      relatedCases: Array.isArray(row.related_cases) ? row.related_cases.map(normalizeServerComplaint) : null,
      parentCaseSummary: row.parent_case_summary ? normalizeServerComplaint(row.parent_case_summary) : null,
      consolidationNotice: row.consolidation_notice || null,
    };
  }

  function upsertLocalComplaint(mapped) {
    if (!mapped || !mapped.id) return null;
    const list = getComplaints();
    const idx = list.findIndex(c => c.id === mapped.id);
    if (idx >= 0) {
      const prev = list[idx];
      list[idx] = {
        ...prev,
        ...mapped,
        timeline: mapped.timeline && mapped.timeline.length ? mapped.timeline : (prev.timeline || []),
      };
    } else {
      list.unshift(mapped);
    }
    if (isSignedIn()) {
      localStorage.setItem(STORAGE_KEYS.DATA_SOURCE, 'api');
    }
    saveComplaints(list);
    return mapped;
  }

  let syncComplaintsPromise = null;
  async function syncComplaints(force = false) {
    if (!isSignedIn()) return getComplaints();
    if (syncComplaintsPromise && !force) return syncComplaintsPromise;
    syncComplaintsPromise = (async () => {
      const res = await apiRequest('api/complaints/index.php', { method: 'GET' });
      if (res.ok && Array.isArray(res.complaints)) {
        const mapped = res.complaints.map(normalizeServerComplaint).filter(Boolean);
        localStorage.setItem(STORAGE_KEYS.DATA_SOURCE, 'api');
        saveComplaints(mapped);
        return mapped;
      }
      return getComplaints();
    })().finally(() => { syncComplaintsPromise = null; });
    return syncComplaintsPromise;
  }

  async function syncComplaint(id) {
    const ref = normalizeReference(id);
    if (!isSignedIn()) return getComplaintById(ref);
    const res = await apiRequest(`api/complaints/index.php?id=${encodeURIComponent(ref)}`, { method: 'GET' });
    if (res.ok && res.complaint) {
      const mapped = normalizeServerComplaint(res.complaint);
      upsertLocalComplaint(mapped);
      return mapped;
    }
    return null;
  }

  async function runServerTransition(id, action, payload = {}) {
    if (!isSignedIn()) return null;
    const res = await apiRequest('api/complaints/transition.php', {
      method: 'POST',
      body: JSON.stringify({ id, action, ...payload })
    });
    if (!res.ok) {
      throw new Error(res.error || 'Could not complete workflow action.');
    }
    if (res.complaint) {
      const mapped = normalizeServerComplaint(res.complaint);
      upsertLocalComplaint(mapped);
      return mapped;
    }
    return null;
  }

  // Case references are random, e.g. AMB-7K3Q-X9PD, and are all a person needs to track a
  // case (decided 6 Dec 2026: no separate PIN). Same rules as ComplaintStateMachine.php:
  // Crockford base-32, no I, L, O or U. Old references (CMP-101) still work when signed in.
  const REFERENCE_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
  const RANDOM_REFERENCE = /^AMB-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$/;

  function newReference() {
    const bytes = new Uint8Array(8);
    crypto.getRandomValues(bytes);
    const chars = Array.from(bytes, b => REFERENCE_ALPHABET[b % 32]).join('');
    return `AMB-${chars.slice(0, 4)}-${chars.slice(4)}`;
  }

  // "amb 7k3q x9pd" -> "AMB-7K3Q-X9PD"; O is read as 0, I and L as 1.
  function normalizeReference(raw) {
    const upper = String(raw || '').trim().toUpperCase();
    const compact = upper.replace(/[\s\-_]+/g, '');
    if (compact.startsWith('AMB') && compact.length === 11) {
      const body = compact.slice(3).replace(/O/g, '0').replace(/[IL]/g, '1');
      const candidate = `AMB-${body.slice(0, 4)}-${body.slice(4)}`;
      if (RANDOM_REFERENCE.test(candidate)) return candidate;
    }
    return upper;
  }

  // A small copy button for a case reference. Markup only: one listener on the page
  // (below) handles every button, including ones in tables drawn later.
  const COPY_ICON = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>';
  const COPIED_ICON = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';

  function copyRefButton(ref) {
    const safe = String(ref || '').replace(/[^A-Za-z0-9-]/g, '');
    return `<button type="button" class="copy-ref-btn" data-ref="${safe}" title="Copy reference" aria-label="Copy reference ${safe}">${COPY_ICON}</button>`;
  }

  async function copyText(text) {
    try {
      await navigator.clipboard.writeText(text);
      return true;
    } catch (_) {
      // Older phones, or a page not served over HTTPS.
      const area = document.createElement('textarea');
      area.value = text;
      area.setAttribute('readonly', '');
      area.style.position = 'fixed';
      area.style.opacity = '0';
      document.body.appendChild(area);
      area.select();
      let ok = false;
      try { ok = document.execCommand('copy'); } catch (_) { ok = false; }
      area.remove();
      return ok;
    }
  }

  document.addEventListener('click', async (e) => {
    const btn = e.target.closest && e.target.closest('.copy-ref-btn');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation(); // don't also open the row or card it sits in
    const ref = btn.dataset.ref || '';
    if (!ref) return;
    if (await copyText(ref)) {
      btn.classList.add('copied');
      btn.innerHTML = COPIED_ICON;
      showToast(`Reference ${ref} copied`, 'success', 2000);
      setTimeout(() => { btn.classList.remove('copied'); btn.innerHTML = COPY_ICON; }, 1600);
    } else {
      showToast('Could not copy. Select the reference and copy it yourself.', 'error', 3500);
    }
  });

  function getComplaintById(id) {
    const list = getComplaints();
    const ref = normalizeReference(id);
    return list.find(c => c.id === ref) || null;
  }

  function isDisciplinary(c) {
    return c.track === 'disciplinary' || c.severity === 'serious';
  }

  // Demo copy of src/Security/AccessPolicy.php. The real check runs on the server;
  // this keeps the demo pages honest about who sees what.
  function canView(user, c) {
    if (!user || !c) return false;
    switch (user.role) {
      case 'student': {
        const sid = String(user.studentId || user.institutional_id || '').trim().toLowerCase();
        return (!!sid && String(c.studentId || '').trim().toLowerCase() === sid)
          || (!!user.id && !!c.studentUuid && String(c.studentUuid) === String(user.id));
      }
      case 'teacher':
        return !isDisciplinary(c) && TEACHER_STATUSES.includes(c.status) && c.assignedTeacher === user.name;
      case 'hod':
        // Nobody handles a complaint about themselves (6 Dec 2026): the HoD named in a
        // complaint sees it only as the teacher concerned, and the VPAA handles it.
        if (c.assignedTeacher === user.name) {
          return !isDisciplinary(c) && TEACHER_STATUSES.includes(c.status);
        }
        return !isDisciplinary(c) && (c.handlerRole || 'hod') === 'hod';
      case 'gender':
        return isDisciplinary(c) && !!c.isGenderRelated;
      case 'dc':
        return isDisciplinary(c) || COMMITTEE_STATUSES.includes(c.status);
      case 'vpaa':
        // Academic authority: the academic track only.
        return !isDisciplinary(c);
      case 'president':
        return true;
      default:
        return false;
    }
  }

  function getComplaintsForUser(user) {
    return getComplaints().filter(c => canView(user, c));
  }

  // ---- System administrator and course roster (decided 5 Dec 2026) ----
  // Mirrors src/Admin/RoleManager.php and src/Roster/*.php. The sysadmin manages
  // accounts, roles, and the semester, and never sees complaints (canView has no
  // sysadmin case). Each HoD manages their own department's course roster.
  // Teachers are matched by staff ID, never by name.
  const ADMIN_KEYS = {
    ACCOUNTS: 'ambo_cms_accounts',
    ROLE_REQUESTS: 'ambo_cms_role_requests',
    ADMIN_LOG: 'ambo_cms_admin_log',
    SEMESTER: 'ambo_cms_current_semester',
    ROSTER: 'ambo_cms_roster'
  };
  const SENSITIVE_ROLES = ['dc', 'vpaa', 'president', 'sysadmin'];
  const ASSIGNABLE_ROLES = ['student', 'teacher', 'hod', 'gender', 'dc', 'vpaa', 'president', 'sysadmin'];
  const ROLE_NAMES = {
    student: 'Student', teacher: 'Teacher', hod: 'Head of Department', gender: 'Gender Directorate',
    dc: 'Disciplinary Committee member', vpaa: 'Vice President for Academic Affairs',
    president: 'University President', sysadmin: 'System administrator'
  };
  const SEMESTER_RE = /^(\d{4})\/(\d{2})-S[123]$/;
  const DEFAULT_ACCOUNTS = [
    { id: 'acc-stu-1', fullName: 'Abebe Kebede', staffId: 'ugr/12345/16', role: 'student', department: 'Information Technology', email: 'abebe.k@student.ambou.edu.et', active: true },
    { id: 'acc-tch-1', fullName: 'Mr. Eyuel', staffId: 'FAC/4891/08', role: 'teacher', department: 'Information Technology', email: 'eyuel.t@staff.ambou.edu.et', active: true },
    { id: 'acc-tch-2', fullName: 'Mrs. Hana', staffId: 'FAC/5000/09', role: 'teacher', department: 'Information Technology', email: 'hana.m@staff.ambou.edu.et', active: true },
    { id: 'acc-tch-3', fullName: 'Dr. Worku', staffId: 'FAC/6000/05', role: 'teacher', department: 'Information Technology', email: 'worku.b@staff.ambou.edu.et', active: true },
    { id: 'acc-tch-4', fullName: 'Mr. Bekele', staffId: 'FAC/7000/12', role: 'teacher', department: 'Information Technology', email: 'bekele.a@staff.ambou.edu.et', active: true },
    { id: 'acc-hod-1', fullName: 'Dr. Gemechu', staffId: 'HOD/1022/02', role: 'hod', department: 'Information Technology', email: 'gemechu.d@staff.ambou.edu.et', active: true },
    { id: 'acc-gen-1', fullName: 'Sister Aster', staffId: 'DIR/5512/03', role: 'gender', department: 'Gender Directorate', email: 'gender.office@ambou.edu.et', active: true },
    { id: 'acc-asd-1', fullName: 'Dr. Daniel', staffId: 'UDC/7710/05', role: 'dc', department: 'Disciplinary Committee', email: 'discipline.chair@ambou.edu.et', active: true },
    { id: 'acc-vpa-1', fullName: 'Dr. Tolosa', staffId: 'VPAA/0002/03', role: 'vpaa', department: 'Academic Affairs', email: 'vpaa@ambou.edu.et', active: true },
    { id: 'acc-pre-1', fullName: 'Prof. Bayisa', staffId: 'EXEC/0001/01', role: 'president', department: 'Office of the President', email: 'president@ambou.edu.et', active: true },
    { id: 'acc-sys-1', fullName: 'Ato Kebede (ICT)', staffId: 'ICT/0007/10', role: 'sysadmin', department: 'ICT Directorate', email: 'ict.kebede@ambou.edu.et', active: true },
    { id: 'acc-sys-2', fullName: 'W/ro Meron (ICT)', staffId: 'ICT/0008/12', role: 'sysadmin', department: 'ICT Directorate', email: 'ict.meron@ambou.edu.et', active: true }
  ];
  // Seed roster for the demo, in the shape the Registrar's spreadsheet gives us.
  const DEFAULT_ROSTER_ROWS = [
    ['SAD', 'System Analysis & Design', 'A', 'FAC/4891/08'],
    ['IP', 'Internet Programming', 'A', 'FAC/4891/08'],
    ['IP', 'Internet Programming', 'B', 'FAC/5000/09'],
    ['DSA', 'Data Structures & Algorithms', 'A', 'FAC/4891/08'],
    ['DSA', 'Data Structures & Algorithms', 'B', 'FAC/6000/05'],
    ['FDBS', 'Fundamentals of Database Systems', 'A', 'FAC/5000/09'],
    ['FDBS', 'Fundamentals of Database Systems', 'B', 'HOD/1022/02'], // the HoD teaches too
    ['OS', 'Operating Systems', 'A', 'FAC/7000/12'],
    ['DISCRETE MATHS', 'Discrete Mathematics', 'A', 'FAC/6000/05']
  ];

  function readStore(key, fallback) {
    try {
      const raw = localStorage.getItem(key);
      return raw ? JSON.parse(raw) : fallback;
    } catch (e) { return fallback; }
  }
  function writeStore(key, value) { localStorage.setItem(key, JSON.stringify(value)); }
  function newId(prefix) { return `${prefix}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 7)}`; }
  function nowStamp() { return new Date().toISOString().replace('T', ' ').substring(0, 16); }

  function getAccounts() {
    let list = readStore(ADMIN_KEYS.ACCOUNTS, null);
    if (!list) { list = DEFAULT_ACCOUNTS.map(a => ({ ...a })); writeStore(ADMIN_KEYS.ACCOUNTS, list); }
    return list;
  }
  function findAccountByStaffId(staffId) {
    const want = String(staffId || '').trim().toLowerCase();
    return getAccounts().find(a => a.staffId.toLowerCase() === want) || null;
  }
  function getCurrentSemester() { return readStore(ADMIN_KEYS.SEMESTER, '2026/27-S1'); }
  function assertSemester(sem) {
    const m = SEMESTER_RE.exec(String(sem || '').trim());
    if (!m) throw new Error('Write the semester as academic year and term, e.g. 2026/27-S1.');
    if (Number(m[2]) !== (Number(m[1]) + 1) % 100) throw new Error('The academic year looks wrong. It should be like 2026/27.');
  }

  function adminLog(action, target, details) {
    const actor = getCurrentUser() || {};
    const log = readStore(ADMIN_KEYS.ADMIN_LOG, []);
    log.unshift({ at: nowStamp(), actor: actor.name || 'system', actorRole: actor.role || 'system', action, target, details: details || '' });
    writeStore(ADMIN_KEYS.ADMIN_LOG, log.slice(0, 300));
  }
  function getAdminLog() { return readStore(ADMIN_KEYS.ADMIN_LOG, []); }

  function requireRole(roles, message) {
    const u = getCurrentUser();
    if (!u || !roles.includes(u.role)) throw new Error(message || 'You are not allowed to do this.');
    return u;
  }
  function requireSysadmin() { return requireRole(['sysadmin'], 'Only a system administrator can do this.'); }
  const isFlagActive = (v) => ![false, 0, '0', 'f', 'false'].includes(v);
  function saveAccount(updated) {
    writeStore(ADMIN_KEYS.ACCOUNTS, getAccounts().map(a => (a.id === updated.id ? updated : a)));
  }
  function updateAccount(accountId, patch) {
    const target = getAccounts().find(a => a.id === accountId);
    if (!target) throw new Error('Account not found.');
    const next = { ...target, ...patch };
    saveAccount(next);
    return next;
  }
  function assertNotLastSysadmin(accountId) {
    const others = getAccounts().filter(a => a.role === 'sysadmin' && a.active && a.id !== accountId);
    if (others.length < 1) throw new Error('This is the last active system administrator. Appoint another one first.');
  }

  const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;
  const ALLOWED_UPLOAD_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'mp3', 'm4a'];
  const MINUTES_UPLOAD_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

  function validateOptionalEmail(rawEmail) {
    const email = String(rawEmail || '').trim();
    if (!email) return null;
    if (email.length > 254) {
      throw new Error('That email address does not look right (maximum 254 characters). You can also leave it blank.');
    }
    const atIdx = email.indexOf('@');
    if (atIdx <= 0 || atIdx !== email.lastIndexOf('@')) {
      throw new Error('Enter a valid email address, or leave it blank.');
    }
    const local = email.slice(0, atIdx);
    const domain = email.slice(atIdx + 1).toLowerCase();
    if (
      local.length > 64 ||
      local.startsWith('.') || local.endsWith('.') || local.includes('..') ||
      !/^[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+$/.test(local) ||
      !/^[a-z0-9-]+(\.[a-z0-9-]+)+$/.test(domain)
    ) {
      throw new Error('Enter a valid email address, or leave it blank.');
    }
    if (domain === 'invalid' || domain.endsWith('.invalid')) {
      throw new Error('Enter a real email address, not an internal .invalid address.');
    }
    return email;
  }

  function validateUploadFile(file, allowedExtensions = ALLOWED_UPLOAD_EXTENSIONS) {
    if (!file) return null;
    const name = String(file.name || '').trim();
    const ext = (name.includes('.') ? name.split('.').pop() : '').toLowerCase();
    if (!ext || !allowedExtensions.includes(ext)) {
      const listLabel = allowedExtensions.map(e => e.toUpperCase()).join(', ');
      return `Unsupported file type (${ext ? '.' + ext : 'unknown'}). Allowed: ${listLabel}.`;
    }
    if (!Number.isFinite(file.size) || file.size <= 0) {
      return 'The selected file is empty.';
    }
    if (file.size > MAX_UPLOAD_BYTES) {
      const mb = (file.size / (1024 * 1024)).toFixed(2);
      return `File is too large (${mb} MB). Maximum allowed size is 5 MB.`;
    }
    return null;
  }

  function validateInstitutionalId(rawId, role) {
    const id = String(rawId || '').trim();
    if (!id) throw new Error('Enter the staff or student ID.');
    if (id.length > 40) throw new Error('ID cannot exceed 40 characters.');
    if (role === 'student') {
      const m = id.match(/^(ugr|pgr)\/(\d{4,6})\/(\d{2})$/i);
      if (!m) throw new Error('Student ID must match e.g. ugr/12345/16 (or pgr/12345/16).');
      return `${m[1].toLowerCase()}/${m[2]}/${m[3]}`;
    }
    const m = id.match(/^([A-Za-z]{2,5})\/(\d{3,5})\/(\d{2})$/);
    if (/^(ugr|pgr)\//i.test(id) || !m) {
      throw new Error('Staff ID must match e.g. FAC/4891/08 (2–5 letters / 3–5 digits / 2-digit year).');
    }
    return `${m[1].toUpperCase()}/${m[2]}/${m[3]}`;
  }

  function adminCreateAccount(data) {
    requireSysadmin();
    const fullName = String(data.fullName || '').trim();
    const rawStaffId = String(data.staffId || '').trim();
    const role = normalizeRole(String(data.role || ''));
    const department = String(data.department || '').trim();
    if (!fullName || fullName.length > 120) throw new Error("Enter the person's full name (up to 120 characters).");
    if (!ASSIGNABLE_ROLES.includes(role)) throw new Error('Choose a valid role.');
    const staffId = validateInstitutionalId(rawStaffId, role);
    const email = validateOptionalEmail(data.email || '') || '';
    if (!department || department.length > 120) throw new Error('Enter the department.');
    if (findAccountByStaffId(staffId)) throw new Error('An account with this ID already exists.');
    const account = { id: newId('acc'), fullName, staffId, role, department, email, active: true };
    writeStore(ADMIN_KEYS.ACCOUNTS, [...getAccounts(), account]);
    adminLog('Account created', `${fullName} (${staffId})`, `Role: ${ROLE_NAMES[role]}.`);
    return account;
  }

  function adminChangeRole(accountId, newRole, reason) {
    const me = requireSysadmin();
    newRole = normalizeRole(newRole);
    reason = String(reason || '').trim();
    const target = getAccounts().find(a => a.id === accountId);
    if (!target) throw new Error('Account not found.');
    if (target.staffId === me.staffId) throw new Error('You cannot change your own role. Ask another system administrator.');
    if (!ASSIGNABLE_ROLES.includes(newRole)) throw new Error('Choose a valid role.');
    if (target.role === newRole) throw new Error('This account already has that role.');
    if (target.role === 'student') throw new Error('A student account cannot be changed to a staff role.');
    if (newRole === 'student') throw new Error('A staff account cannot be changed to a student role.');
    if (!reason) throw new Error('Give a reason for the change (e.g. the appointment letter).');
    if (target.role === 'sysadmin') assertNotLastSysadmin(target.id);

    const from = target.role;
    updateAccount(target.id, { role: newRole });
    adminLog('Role changed', `${target.fullName} (${target.staffId})`, `${ROLE_NAMES[from]} → ${ROLE_NAMES[newRole]}. Reason: ${reason}`);
    return { status: 'applied' };
  }

  function getPendingRoleRequests() {
    requireSysadmin();
    return readStore(ADMIN_KEYS.ROLE_REQUESTS, []).filter(r => r.status === 'pending');
  }

  function adminDecideRequest(requestId, approve, note) {
    const me = requireSysadmin();
    const reqs = readStore(ADMIN_KEYS.ROLE_REQUESTS, []);
    const req = reqs.find(r => r.id === requestId);
    if (!req || req.status !== 'pending') throw new Error('This request is no longer waiting for a decision.');
    if (req.requestedBy === me.staffId) throw new Error('A different system administrator must approve this. You made the request.');
    if (req.targetStaffId === me.staffId) throw new Error('You cannot decide a request about your own account.');
    const target = getAccounts().find(a => a.id === req.targetId);
    const stale = !target || target.role !== req.fromRole;
    req.status = approve && !stale ? 'approved' : 'rejected';
    req.decidedBy = me.staffId;
    req.decidedAt = nowStamp();
    writeStore(ADMIN_KEYS.ROLE_REQUESTS, reqs);
    if (req.status === 'approved') {
      saveAccount({ ...target, role: req.toRole });
      adminLog('Role change approved', `${req.targetName} (${req.targetStaffId})`, `${ROLE_NAMES[req.fromRole]} → ${ROLE_NAMES[req.toRole]}. Requested by ${req.requestedByName}, approved by ${me.name}.`);
    } else {
      adminLog('Role change rejected', `${req.targetName} (${req.targetStaffId})`, stale ? "The account's role changed since the request was made." : (note || 'No note.'));
      if (approve && stale) throw new Error("The account's role changed since this request was made, so it was rejected. Make a new request if it is still needed.");
    }
    return req;
  }

  function adminUpdateEmail(accountId, email) {
    requireSysadmin();
    const target = getAccounts().find(a => a.id === accountId);
    if (!target) throw new Error('Account not found.');
    const clean = validateOptionalEmail(email) || '';
    const updated = updateAccount(target.id, { email: clean });
    adminLog('Account email updated', `${updated.fullName} (${updated.staffId})`, clean ? 'Email saved.' : 'Email cleared.');
    return updated;
  }

  function adminSetActive(accountId, active, reason) {
    const me = requireSysadmin();
    const target = getAccounts().find(a => a.id === accountId);
    if (!target) throw new Error('Account not found.');
    if (target.staffId === me.staffId) throw new Error('You cannot deactivate your own account.');
    const trimmedReason = String(reason || '').trim();
    if (!trimmedReason || trimmedReason.length > 500) throw new Error('Give a reason (up to 500 characters, e.g. left the university).');
    if (!active && target.role === 'sysadmin') assertNotLastSysadmin(target.id);
    const updated = updateAccount(target.id, { active: !!active });
    adminLog(active ? 'Account reactivated' : 'Account deactivated', `${updated.fullName} (${updated.staffId})`, trimmedReason);
    return updated;
  }

  function setCurrentSemester(sem) {
    requireSysadmin();
    sem = String(sem || '').trim();
    assertSemester(sem);
    const old = getCurrentSemester();
    writeStore(ADMIN_KEYS.SEMESTER, sem);
    adminLog('Current semester changed', 'Setting', `${old} → ${sem}`);
  }

  // Roster ---------------------------------------------------------------
  function getRosterAll() {
    let list = readStore(ADMIN_KEYS.ROSTER, null);
    if (!list) {
      list = DEFAULT_ROSTER_ROWS.map(([code, name, section, staffId]) => {
        const t = findAccountByStaffId(staffId);
        return { id: newId('off'), department: 'Information Technology', semester: '2026/27-S1', courseCode: code, courseName: name,
          source: 'manual' };
      });
      writeStore(ADMIN_KEYS.ROSTER, list);
    }
    return list;
  }
  function assertCanManageRoster(department) {
    const u = requireRole(['hod'], 'Only a Head of Department can manage the course list.');
    if (String(u.department || '').toLowerCase() !== String(department || '').toLowerCase()) {
      throw new Error("You can only manage your own department's course list.");
    }
    return u;
  }
  function withTeacher(entry) {
    const t = getAccounts().find(a => a.id === entry.teacherId) || {};
    return { ...entry, teacherName: t.fullName || '(unknown)', teacherActive: !!t.active };
  }
  function getRoster(department, semester) {
    assertCanManageRoster(department);
    assertSemester(semester);
    return getRosterAll().filter(e => e.department === department && e.semester === semester).map(withTeacher)
      .sort((a, b) => (a.courseCode + a.section + a.teacherName).localeCompare(b.courseCode + b.section + b.teacherName));
  }

  // Names a student may choose for a course this semester (active teachers only).
  function getTeachersForCourse(course, department) {
    const sem = getCurrentSemester();
    const dept = department || 'Information Technology';
    const code = String(course || '').trim().toUpperCase();
    const names = getRosterAll()
      .filter(e => e.department === dept && e.semester === sem && e.courseCode.toUpperCase() === code)
      .map(withTeacher).filter(e => e.teacherActive).map(e => e.teacherName);
    return [...new Set(names)].sort();
  }

  function validateRosterSyntax(rec) {
    const out = {
      courseCode: String(rec.courseCode || '').trim().toUpperCase(),
      courseName: String(rec.courseName || '').trim().slice(0, 160),
      section: String(rec.section || '').trim().toUpperCase() || 'A',
      teacherStaffId: String(rec.teacherStaffId || '').trim(),
      teacherId: null, teacherName: '', error: null, warning: null
    };
    if (!out.courseCode) { out.error = 'Course code is empty.'; return out; }
    if (out.courseCode.length > 20 || !/^[\p{L}\p{N} .\/-]+$/u.test(out.courseCode)) { out.error = `Course code "${out.courseCode}" is not valid (letters, numbers, spaces, . / - only; up to 20).`; return out; }
    if (out.section.length > 10) { out.error = 'Section is longer than 10 characters.'; return out; }
    if (!out.teacherStaffId) { out.error = 'Staff ID is empty. Teachers are matched by staff ID, not by name.'; return out; }
    if (out.teacherStaffId.length > 40) { out.error = 'Staff ID cannot exceed 40 characters.'; return out; }
    return out;
  }

  function validateRosterRow(rec) {
    const out = validateRosterSyntax(rec);
    if (out.error) return out;
    const t = findAccountByStaffId(out.teacherStaffId);
    if (!t) { out.error = `No account has staff ID ${out.teacherStaffId}. Ask ICT to create it first.`; return out; }
    // Heads of Department teach too; a complaint about the department's own HoD goes to the VPAA.
    if (!['teacher', 'hod'].includes(t.role)) { out.error = `${t.fullName} (${out.teacherStaffId}) is not a teaching account.`; return out; }
    if (!t.active) { out.error = `${t.fullName} (${out.teacherStaffId}) has been deactivated.`; return out; }
    out.teacherId = t.id;
    out.teacherName = t.fullName;
    out.teacherStaffId = t.staffId;
    return out;
  }

  function addRosterEntry(department, semester, data) {
    assertCanManageRoster(department);
    assertSemester(semester);
    const v = validateRosterRow(data);
    if (v.error) throw new Error(v.error);
    const list = getRosterAll();
    if (list.some(e => e.department === department && e.semester === semester && e.courseCode === v.courseCode && e.section === v.section && e.teacherId === v.teacherId)) {
      throw new Error('This teacher is already listed for that course and section.');
    }
    const entry = { id: newId('off'), department, semester, courseCode: v.courseCode, courseName: v.courseName, section: v.section,
      teacherId: v.teacherId, teacherStaffId: v.teacherStaffId, source: 'manual' };
    writeStore(ADMIN_KEYS.ROSTER, [...list, entry]);
    adminLog('Course entry added', `${department}, ${semester}`, `${v.courseCode} section ${v.section}: ${v.teacherName} (${v.teacherStaffId})`);
    return entry;
  }

  function removeRosterEntry(entryId) {
    const list = getRosterAll();
    const entry = list.find(e => e.id === entryId);
    if (!entry) throw new Error('That course entry was not found.');
    assertCanManageRoster(entry.department);
    writeStore(ADMIN_KEYS.ROSTER, list.filter(e => e.id !== entryId));
    const t = withTeacher(entry);
    adminLog('Course entry removed', `${entry.department}, ${entry.semester}`, `${entry.courseCode} section ${entry.section}: ${t.teacherName} (${entry.teacherStaffId})`);
  }

  function mapServerRosterEntry(r) {
    return {
      id: String(r.id || ''),
      courseCode: String(r.course_code || ''),
      courseName: String(r.course_name || ''),
      section: String(r.section || 'A'),
      source: String(r.source || ''),
      teacherUuid: String(r.teacher_uuid || ''),
      teacherName: String(r.teacher_name || '(unknown)'),
      teacherStaffId: String(r.teacher_staff_id || ''),
      teacherActive: isFlagActive(r.teacher_active),
    };
  }

  async function fetchRosterOnServer(department, semester = '') {
    const qs = new URLSearchParams({ department: String(department || '') });
    if (semester) qs.set('semester', String(semester));
    const res = await apiRequest(`api/roster/index.php?${qs.toString()}`, { method: 'GET' });
    if (!res.ok) {
      throw new Error(res.error || 'Could not load course list.');
    }
    return {
      department: res.department || department,
      semester: res.semester || semester,
      entries: Array.isArray(res.entries) ? res.entries.map(mapServerRosterEntry) : [],
    };
  }

  function postJson(path, body) {
    return apiRequest(path, { method: 'POST', body: JSON.stringify(body) });
  }

  async function postRoster(path, body, errorMsg) {
    const res = await postJson(path, body);
    if (!res.ok) throw new Error(res.error || errorMsg);
    return res;
  }

  async function addRosterEntryOnServer(department, semester, data) {
    const sem = String(semester || '').trim();
    assertSemester(sem);
    const syntax = validateRosterSyntax(data);
    if (syntax.error) throw new Error(syntax.error);
    const res = await postRoster('api/roster/entry.php', {
      action: 'add',
      department,
      semester: sem,
      course_code: syntax.courseCode,
      course_name: syntax.courseName,
      section: syntax.section,
      teacher_staff_id: syntax.teacherStaffId,
    }, 'Could not add course entry.');
    return res.entry;
  }

  async function removeRosterEntryOnServer(entryId) {
    await postRoster('api/roster/entry.php', { action: 'remove', id: entryId }, 'Could not remove course entry.');
    return true;
  }

  function canWithdraw(user, c) {
    return !!user && user.role === 'student' && canView(user, c) && c.track === 'academic' && !FINAL_STATUSES.includes(c.status) && c.status !== 'flagged_investigation';
  }

  function addComplaint(data) {
    const list = getComplaints();
    let newId = data.id ? normalizeReference(data.id) : newReference();
    if (!data.id) {
      while (list.some(c => c.id === newId)) newId = newReference();
    } else if (list.some(c => c.id === newId)) {
      return list.find(c => c.id === newId);
    }
    const now = new Date();
    const dateStr = now.toISOString().split('T')[0];
    const timeStr = now.toISOString().replace('T', ' ').substring(0, 16);

    const isMisconduct = data.track === 'disciplinary' || data.severity === 'serious' || MISCONDUCT_CATEGORIES.includes(data.category);
    const isGenderRelated = isMisconduct && (!!data.isGenderRelated || data.category === GENDER_CATEGORY);
    const teacherName = (data.teacherName || '').trim().slice(0, 120) || null;
    const track = isMisconduct ? 'disciplinary' : 'academic';
    const isIdentitySealed = !!(data.isIdentitySealed || data.isAnonymous);
    // Disciplinary complaints go straight to Disciplinary Committee (decided 2 Dec 2026).
    const initialStatus = track === 'disciplinary' ? 'dc_intake' : 'pending';

    const timeline = [
      {
        time: timeStr,
        title: isIdentitySealed ? 'Complaint Submitted (Sealed Identity)' : 'Complaint Submitted',
        text: (isIdentitySealed
          ? `Submitted with a sealed identity. The teacher will not see who sent it.`
          : `Complaint registered by ${data.studentName || 'student'}.`)
          + (teacherName ? ` Teacher named by the student: ${teacherName}.` : '')
      }
    ];

    if (track === 'disciplinary') {
      timeline.push({
        time: timeStr,
        title: 'Received by Disciplinary Committee',
        text: 'Routed directly to the Disciplinary Committee. The course teacher is not informed.'
          + (isGenderRelated ? ' Marked gender-related: the Gender Directorate can follow the case (read-only).' : '')
      });
    } else {
      const dept = data.department || 'Information Technology';
      const handler = handlerFor(teacherName, dept);
      timeline.push({
        time: timeStr,
        title: handler === 'vpaa' ? 'Pending VPAA Review' : 'Pending Department Review',
        text: handler === 'vpaa'
          ? 'The teacher named is the Head of Department, so the Vice President for Academic Affairs handles this complaint.'
          : `Awaiting triage by the ${dept} Head of Department.`
      });
    }

    const newRecord = {
      id: newId,
      studentName: data.studentName || 'Student',
      studentId: data.studentId || 'ugr/00000/16',
      department: data.department || 'Information Technology',
      course: data.course || 'General',
      category: data.category || 'Assessment & Grading',
      track: track,
      isGenderRelated: isGenderRelated,
      isIdentitySealed: isIdentitySealed,
      isAnonymous: isIdentitySealed,
      severity: data.severity || (track === 'disciplinary' ? 'serious' : 'normal'),
      urgency: data.urgency || (track === 'disciplinary' ? 'critical' : 'medium'),
      title: data.title || 'Untitled Complaint',
      message: data.message || '',
      status: initialStatus,
      assignedTeacher: teacherName,
      // A complaint about this department's own HoD is handled by the VPAA instead.
      handlerRole: handlerFor(teacherName, data.department || 'Information Technology'),
      adminRemark: track === 'disciplinary' ? 'Received directly by the Disciplinary Committee.' : null,
      teacherReply: null,
      teacherAttachment: null,
      declineReason: null,
      declineReasonType: null,
      committeeDecision: null,
      presidentialDecree: null,
      academicDetermination: null,
      submittedDate: dateStr,
      incidentDate: data.incidentDate || dateStr,
      attachmentName: data.attachmentName || null,
      timeline: timeline
    };

    list.unshift(newRecord);
    saveComplaints(list);
    return newRecord;
  }

  function updateComplaintStatus(id, updates) {
    const list = getComplaints();
    const idx = list.findIndex(c => c.id === id);
    if (idx === -1) return null;

    const item = list[idx];
    const now = new Date().toISOString().replace('T', ' ').substring(0, 16);

    for (const k of ['status', 'track', 'severity']) {
      if (updates[k]) item[k] = updates[k];
    }
    if (updates.isIdentitySealed !== undefined) {
      item.isIdentitySealed = updates.isIdentitySealed;
      item.isAnonymous = updates.isIdentitySealed;
    }
    for (const k of [
      'assignedTeacher', 'adminRemark', 'teacherReply', 'teacherAttachment',
      'declineReason', 'declineReasonType', 'falseWarning', 'handlerRole',
      'remandCount', 'remandReason', 'hearingDate', 'committeeDecision',
      'presidentialDecree', 'dcRecommendedPenalty', 'council', 'finalPenalty',
      'academicDetermination', 'incidentDate', 'attachmentName', 'parentCaseId'
    ]) {
      if (updates[k] !== undefined) item[k] = updates[k];
    }

    if (updates.timelineEvent) {
      item.timeline.push({
        time: now,
        title: updates.timelineEvent.title,
        text: updates.timelineEvent.text
      });
    }

    list[idx] = item;
    saveComplaints(list);
    return item;
  }

  // --- ACTOR SPECIFIC WORKFLOW ACTIONS ---

  // 1. Department Head: confirm (or correct) the teacher the student named and send the case on
  async function assignTeacher(id, teacherName, isBlindReview, remark, applyToLinked) {
    const existing = getComplaintById(id);
    if (!existing || isDisciplinary(existing)) {
      throw new Error('Disciplinary cases are never sent to a teacher.');
    }
    teacherName = (teacherName || existing.assignedTeacher || '').trim();
    if (!teacherName) {
      throw new Error('Name the teacher concerned before sending the case on.');
    }
    if (isSignedIn()) {
      return runServerTransition(id, 'assign_teacher', {
        assigned_teacher: teacherName,
        blind_review: !!isBlindReview,
        admin_remark: remark || 'Assigned to course teacher for academic review.',
        apply_to_linked: !!applyToLinked,
      });
    }
    const corrected = teacherName !== (existing.assignedTeacher || '');
    const blindNotice = isBlindReview ? ' [Blind Review Protocol Active: Student details redacted]' : '';
    const handlerRole = handlerFor(teacherName, existing.department);
    const handoff = handlerRole !== (existing.handlerRole || 'hod')
      ? (handlerRole === 'vpaa' ? " The teacher named is this department's Head, so the VPAA now handles the complaint." : ' The Head of Department handles the complaint again.')
      : '';
    const who = (getCurrentUser() || {}).role === 'vpaa' ? 'The VPAA' : 'Department Head';
    const updated = updateComplaintStatus(id, {
      status: 'assigned',
      assignedTeacher: teacherName,
      handlerRole,
      adminRemark: (remark || 'Assigned to course teacher for academic review.') + blindNotice,
      timelineEvent: {
        title: isBlindReview ? 'Assigned for Blind Remarking' : 'Assigned to Instructor',
        text: `${corrected ? `${who} corrected the teacher concerned to ${teacherName}` : `${who} confirmed ${teacherName} as the teacher concerned`} and sent the case on.${isBlindReview ? ' Exam paper redacted for blind evaluation.' : ''}${handoff}`
      }
    });
    if (applyToLinked) {
      propagateLinkedDemoAction(id, ['pending'], (child) => {
        assignTeacher(child.id, teacherName, isBlindReview || !!child.isIdentitySealed, remark, false);
      });
    }
    return updated;
  }

  // 2. Department Head: Endorse the teacher's resolution.
  // Not every fix is a grade (attendance, records), so the wording stays neutral; the
  // Registrar is told only when a grade changes. Name kept for existing callers.
  async function endorseGradeToRegistrar(id, remark, applyToLinked) {
    if (isSignedIn()) {
      return runServerTransition(id, 'endorse_grade', {
        remark: remark || 'Department Head endorsed the resolution.',
        apply_to_linked: !!applyToLinked,
      });
    }
    const updated = updateComplaintStatus(id, {
      status: 'resolved',
      adminRemark: `Resolution endorsed: ${remark || 'Department Head endorsed the resolution.'}`,
      timelineEvent: {
        title: 'Resolution Endorsed',
        text: "Department Head endorsed the teacher's fix. The Registrar is told about any grade change. Case resolved."
      }
    });
    if (applyToLinked) {
      propagateLinkedDemoAction(id, ['needs_confirmation', 'pending', 'assigned', 'in_progress'], (child) => {
        updateComplaintStatus(child.id, {
          status: 'resolved',
          adminRemark: `Resolution endorsed: ${remark || 'Department Head endorsed the resolution.'}`,
          timelineEvent: {
            title: 'Resolution Endorsed',
            text: `[Applied from Primary Case ${id}] Department Head endorsed the resolution. The Registrar is told about any grade change. Case resolved.`
          }
        });
      });
    }
    return updated;
  }

  // 2b. Teacher submits response (needs_confirmation or in_progress)
  async function submitTeacherResponse(id, { responseText, teacherStatus, attachmentFile, attachmentName, teacherName } = {}) {
    if (isSignedIn()) {
      let uploadedName = attachmentName || null;
      if (attachmentFile) {
        const up = await uploadAttachment(id, attachmentFile);
        if (!up.ok) throw new Error(up.error || 'Could not upload attachment.');
        uploadedName = attachmentFile.name;
      }
      return runServerTransition(id, 'teacher_respond', {
        teacher_reply: responseText,
        teacher_status: teacherStatus || 'needs_confirmation',
        teacher_attachment: uploadedName,
      });
    }
    const timelineTitle = teacherStatus === 'needs_confirmation'
      ? 'Proposed Resolution Submitted to HoD'
      : 'Teacher Progress Update';
    return updateComplaintStatus(id, {
      status: teacherStatus || 'needs_confirmation',
      teacherReply: responseText,
      teacherAttachment: attachmentName || null,
      assignedTeacher: teacherName,
      timelineEvent: {
        title: timelineTitle,
        text: `Teacher ${teacherName} submitted response: "${responseText.substring(0, 80)}${responseText.length > 80 ? '...' : ''}"`
      }
    });
  }

  // 2c. HoD asks teacher to revise
  async function requestRevision(id, note) {
    if (isSignedIn()) {
      return runServerTransition(id, 'request_revision', { reason: note });
    }
    return updateComplaintStatus(id, {
      status: 'in_progress',
      adminRemark: `Revision requested: ${note}`,
      timelineEvent: {
        title: 'Revision Requested by Admin',
        text: `Admin requested teacher revisions: "${note}"`
      }
    });
  }

  // 2d. VPAA final determination on academic appeal
  async function submitVpaaDetermination(id, determination, warningDecision = null) {
    if (isSignedIn()) {
      const payload = { determination };
      if (warningDecision) payload.warning_decision = warningDecision;
      return runServerTransition(id, 'vpaa_determination', payload);
    }
    return updateComplaintStatus(id, {
      status: 'resolved',
      academicDetermination: determination,
      adminRemark: `VPAA Determination: ${determination}`,
      timelineEvent: {
        title: 'Final decision by the VPAA',
        text: `The Vice President for Academic Affairs decided: "${determination}".`
      }
    });
  }

  // 4. Department Head or Teacher: Escalate Academic Impasse to Academic Affairs (VPAA)
  async function escalateToAcademicAffairs(id, reason) {
    if (isSignedIn()) {
      return runServerTransition(id, 'escalate_vpaa', { reason });
    }
    return updateComplaintStatus(id, {
      status: 'academic_appeal',
      adminRemark: `Escalated to Academic Affairs (VPAA): "${reason}"`,
      timelineEvent: {
        title: 'Escalated to Academic Affairs (VPAA)',
        text: `Case escalated to Vice President for Academic Affairs & College Academic Commission for arbitration. Rationale: "${reason}"`
      }
    });
  }

  // 5. Gender Directorate: Issue Interim Anti-Retaliation Order
  function issueAntiRetaliationOrder(id, orderDetails) {
    return updateComplaintStatus(id, {
      status: 'gender_triaged',
      adminRemark: `Interim Protective Order Issued: ${orderDetails}`,
      timelineEvent: {
        title: 'Anti-Retaliation Order Issued',
        text: `Gender Directorate enacted safe harbor protection: "${orderDetails}". Accused instructor ordered zero contact.`
      }
    });
  }

  // 6. Gender Directorate / HoD: Joint Referral to Disciplinary Committee & University Council
  async function jointReferralToDCandCouncil(id, dossierSummary, isGenderRelated) {
    if (isSignedIn()) {
      return runServerTransition(id, 'refer_to_dc', {
        reason: dossierSummary,
        is_gender_related: !!isGenderRelated,
      });
    }
    // HoD refers a case to Disciplinary Committee. The Council only sees it after Disciplinary Committee sends its recommendation.
    const item = getComplaintById(id);
    if (item) {
      const list = getComplaints();
      const idx = list.findIndex(c => c.id === id);
      list[idx].isGenderRelated = !!isGenderRelated;
      saveComplaints(list);
    }
    return updateComplaintStatus(id, {
      status: 'dc_intake',
      severity: 'serious',
      track: 'disciplinary',
      adminRemark: `Referred to the Disciplinary Committee: ${dossierSummary}`,
      timelineEvent: {
        title: 'Referred to Disciplinary Committee',
        text: 'Department Head referred the case to the Disciplinary Committee. The course teacher no longer has access.'
      }
    });
  }

  // 6b. Disciplinary Committee: schedule a hearing (new disciplinary case, or a complaint the HoD flagged as possibly false)
  // The hearing date becomes the case's deadline (at least 2 days / 48 hours notice for in-person defense).
  async function scheduleHearing(id, hearingDate, applyToLinked) {
    const when = String(hearingDate || '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(when) || isNaN(Date.parse(when))) throw new Error('Write the hearing date as YYYY-MM-DD.');
    if (when < isoDateOffset(0)) throw new Error('The hearing date cannot be in the past.');
    if (when < minHearingDate()) throw new Error('Give at least 2 days (48 hours) notice before the hearing date so the teacher can prepare.');
    if (isSignedIn()) {
      return runServerTransition(id, 'schedule_hearing', {
        hearing_date: when,
        apply_to_linked: !!applyToLinked,
      });
    }
    const again = (getComplaintById(id) || {}).status === 'dc_hearing';
    const updated = updateComplaintStatus(id, {
      status: 'dc_hearing',
      hearingDate: when,
      adminRemark: `Disciplinary Committee hearing scheduled for ${when}. Redacted in-person hearing notice posted on the teacher's Notice Board.`,
      timelineEvent: {
        title: again ? 'New Hearing Date Set' : 'Disciplinary Committee Hearing Scheduled',
        text: `The Disciplinary Committee scheduled an in-person hearing for ${when} (at least 48 hours notice). The case is due by the end of that day.`
      }
    });
    if (applyToLinked) {
      propagateLinkedDemoAction(id, ['dc_intake', 'flagged_investigation', 'dc_hearing'], (child) => {
        scheduleHearing(child.id, when, false);
      });
    }
    return updated;
  }

  // 6c. Disciplinary Committee: this is really an academic matter, send it to the HoD
  async function returnToHod(id, reason) {
    if (isSignedIn()) {
      return runServerTransition(id, 'return_to_hod', { reason });
    }
    return updateComplaintStatus(id, {
      status: 'pending',
      track: 'academic',
      severity: 'normal',
      adminRemark: `Returned to the Department Head by Disciplinary Committee: ${reason}`,
      timelineEvent: {
        title: 'Returned to Department Head',
        text: `The Disciplinary Committee found this is an academic matter and returned it to the Department Head. Reason: "${reason}"`
      }
    });
  }

  // 7. Disciplinary Committee: Formulate Statutory Sanction Recommendation
  async function submitDcRecommendation(id, hearingData) {
    const hearingDate = hearingData.hearingDate || new Date().toISOString().split('T')[0];
    if (isSignedIn()) {
      return runServerTransition(id, 'submit_dc_recommendation', {
        hearing_date: hearingDate,
        finding_ruling: hearingData.findingRuling || 'Substantiated',
        action_recommended: hearingData.actionRecommended,
        decision_text: hearingData.decisionText || hearingData.findings || '',
        apply_to_linked: !!(hearingData && hearingData.applyToLinked),
      });
    }
    const updated = updateComplaintStatus(id, {
      status: 'sanction_recommended',
      committeeDecision: hearingData.decisionText || hearingData.findings,
      dcRecommendedPenalty: hearingData.actionRecommended,
      adminRemark: `Disciplinary Committee Hearing Completed: Recommendation (${hearingData.actionRecommended}) sent to the University Council.`,
      timelineEvent: {
        title: 'Disciplinary Committee Penalty Recommended to the University Council',
        text: `Hearing concluded on ${hearingDate}. Finding: "${hearingData.findingRuling || 'Substantiated'}". Recommended penalty: "${hearingData.actionRecommended}".`
      }
    });
    if (hearingData && hearingData.applyToLinked) {
      propagateLinkedDemoAction(id, ['joint_docket', 'dc_hearing', 'escalated', 'committee_review', 'dc_intake'], (child) => {
        submitDcRecommendation(child.id, { ...hearingData, applyToLinked: false });
      });
    }
    return updated;
  }

  // 7b. Disciplinary Committee: record the University Council's resolution and send to the President.
  // The Council has no login; its signed minutes are the record.
  // Mirrors src/Workflow/CouncilResolution.php.
  const COUNCIL_DECISIONS = ['kept', 'increased', 'decreased'];

  function validateCouncilResolution(complaint, data, today) {
    const dcPenalty = (complaint.dcRecommendedPenalty || '').trim();
    if (!dcPenalty) throw new Error('Disciplinary Committee has not recorded a recommended penalty for this case.');
    const todayStr = today || new Date().toISOString().split('T')[0];
    const date = (data.meetingDate || '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) throw new Error('Enter the Council meeting date.');
    if (date > todayStr) throw new Error('The Council meeting date cannot be in the future.');
    const ref = (data.resolutionRef || '').trim();
    if (!ref || ref.length > 60) throw new Error('Enter the resolution or minute number from the Council minutes.');
    if (!COUNCIL_DECISIONS.includes(data.decision)) throw new Error('Choose what the Council decided: kept, increased or decreased.');
    const reason = (data.reason || '').trim();
    let finalPenalty = dcPenalty;
    if (data.decision !== 'kept') {
      finalPenalty = (data.finalPenalty || '').trim();
      if (!finalPenalty || finalPenalty.length > 200) throw new Error('Enter the penalty the Council decided.');
      if (finalPenalty.toLowerCase() === dcPenalty.toLowerCase()) throw new Error('That is the penalty Disciplinary Committee recommended. Choose "Kept" instead.');
      if (!reason) throw new Error("Give the Council's reason for changing the penalty, as written in the minutes.");
    }
    if (!(data.minutesFileName || '').trim()) throw new Error('Upload the signed Council minutes.');
    return { meetingDate: date, resolutionRef: ref, decision: data.decision, dcPenalty, finalPenalty, reason: reason || null, minutesFileName: data.minutesFileName.trim() };
  }

  async function recordCouncilResolution(id, data) {
    const complaint = getComplaintById(id);
    if (!complaint || complaint.status !== 'sanction_recommended') {
      throw new Error('A Council resolution can only be recorded after Disciplinary Committee has recommended a penalty.');
    }
    const c = validateCouncilResolution(complaint, data);
    if (isSignedIn()) {
      let minutesAttachmentId = data.minutesAttachmentId || null;
      if (!minutesAttachmentId && data.minutesFile) {
        const up = await uploadAttachment(id, data.minutesFile);
        if (!up.ok || !up.attachmentId) {
          throw new Error(up.error || 'Could not upload signed Council minutes.');
        }
        minutesAttachmentId = up.attachmentId;
      }
      return runServerTransition(id, 'record_council_resolution', {
        council_meeting_date: c.meetingDate,
        council_resolution_ref: c.resolutionRef,
        council_decision: c.decision,
        council_final_penalty: c.finalPenalty,
        council_reason: c.reason,
        council_minutes_attachment_id: minutesAttachmentId,
        apply_to_linked: !!(data && data.applyToLinked),
      });
    }
    const councilTitles = {
      increased: 'University Council Increased the Penalty',
      decreased: 'University Council Decreased the Penalty',
      kept: 'University Council Kept the Disciplinary Committee Penalty',
    };
    const change = c.decision === 'kept'
      ? `The Council kept the Disciplinary Committee's penalty: "${c.finalPenalty}".`
      : `Disciplinary Committee recommended "${c.dcPenalty}"; the Council ${c.decision} it to "${c.finalPenalty}". Reason: "${c.reason}".`;
    const updated = updateComplaintStatus(id, {
      status: 'council_decided',
      council: c,
      adminRemark: `University Council ${c.decision} the penalty: ${c.finalPenalty}. Awaiting the President's endorsement.`,
      timelineEvent: {
        title: councilTitles[c.decision] || councilTitles.kept,
        text: `Resolution ${c.resolutionRef} (meeting of ${c.meetingDate}). ${change} Recorded by the Disciplinary Committee from the signed minutes (${c.minutesFileName}).`
      }
    });
    if (data && data.applyToLinked) {
      propagateLinkedDemoAction(id, ['sanction_recommended'], (child) => {
        recordCouncilResolution(child.id, { ...data, applyToLinked: false });
      });
    }
    return updated;
  }

  // The teacher a disciplinary case names is told the final decision, and nothing else.
  function getTeacherNotices(teacherName) {
    let all = [];
    try { all = JSON.parse(localStorage.getItem(STORAGE_KEYS.TEACHER_NOTICES) || '[]'); } catch (e) { all = []; }
    return teacherName ? all.filter(n => n.teacher === teacherName) : all;
  }

  function buildTeacherNoticeEntry(id, status, live, notice = null) {
    const isFinal = ['resolved', 'president_review'].includes(status);
    const council = live && live.council ? live.council : null;
    const rawDecision = (live && live.finalPenalty) || (council && council.finalPenalty) || (notice && notice.decision);
    return {
      id,
      status,
      hearingDate: (live && live.hearingDate) || (notice && notice.hearingDate) || null,
      remandCount: Number((live && live.remandCount) || 0),
      decision: isFinal ? (rawDecision || 'See formal decree') : null,
      councilRef: isFinal ? ((council && council.resolutionRef) || (notice && notice.councilRef) || null) : null,
      issuedOn: (notice && notice.issuedOn) || (live && live.submittedDate) || new Date().toISOString().split('T')[0],
      appealDeadlineAt: isFinal ? ((live && live.appealDeadlineAt) || (notice && notice.appealDeadlineAt) || null) : null,
      department: isFinal ? ((live && live.department) || (notice && notice.department) || null) : null,
      category: isFinal ? ((live && live.category) || (notice && notice.category) || null) : null,
      committeeDecision: isFinal ? ((live && live.committeeDecision) || (notice && notice.committeeDecision) || null) : null,
      dcRecommendedPenalty: isFinal ? ((live && live.dcRecommendedPenalty) || (notice && notice.dcRecommendedPenalty) || null) : null,
      councilMeetingDate: isFinal ? ((council && council.meetingDate) || (notice && notice.councilMeetingDate) || null) : null,
      councilDecision: isFinal ? ((council && council.decision) || (notice && notice.councilDecision) || null) : null,
      councilReason: isFinal ? ((council && council.reason) || (notice && notice.councilReason) || null) : null,
      presidentialDecree: isFinal ? ((live && live.presidentialDecree) || (notice && notice.presidentialDecree) || null) : null,
    };
  }

  function getDisciplinaryDecisionsForTeacher(user) {
    if (!user || !['teacher', 'hod'].includes(user.role)) return [];
    const byId = new Map();
    const ACTIVE_NOTICE_STATUSES = ['dc_hearing', 'sanction_recommended', 'council_decided', 'resolved', 'president_review'];
    getTeacherNotices(user.name).forEach(n => {
      const live = getComplaintById(n.caseId);
      const st = (live && live.status) || n.status || 'resolved';
      byId.set(n.caseId, buildTeacherNoticeEntry(n.caseId, st, live, n));
    });
    getComplaints().forEach(c => {
      if (isDisciplinary(c) && ACTIVE_NOTICE_STATUSES.includes(c.status) && c.assignedTeacher === user.name && !byId.has(c.id)) {
        byId.set(c.id, buildTeacherNoticeEntry(c.id, c.status, c, null));
      }
    });
    return Array.from(byId.values());
  }

  function notifyTeacherOfDecision(complaint, finalPenalty) {
    if (!complaint.assignedTeacher) return null;
    const all = getTeacherNotices().filter(n => !(n.caseId === complaint.id && n.teacher === complaint.assignedTeacher));
    const deadline = new Date(Date.now() + 7 * 86400000).toISOString();
    const council = complaint.council || null;
    const notice = {
      teacher: complaint.assignedTeacher,
      caseId: complaint.id,
      decision: finalPenalty,
      councilRef: council ? council.resolutionRef : null,
      department: complaint.department || null,
      category: complaint.category || null,
      committeeDecision: complaint.committeeDecision || null,
      dcRecommendedPenalty: complaint.dcRecommendedPenalty || null,
      councilMeetingDate: council ? council.meetingDate : null,
      councilDecision: council ? council.decision : null,
      councilReason: council ? council.reason : null,
      presidentialDecree: complaint.presidentialDecree || null,
      issuedOn: new Date().toISOString().split('T')[0],
      appealDeadlineAt: deadline,
      status: 'resolved'
    };
    all.unshift(notice);
    localStorage.setItem(STORAGE_KEYS.TEACHER_NOTICES, JSON.stringify(all));
    return notice;
  }

  async function teacherAppealDecision(caseId, grounds) {
    const user = getCurrentUser();
    if (!user || !['teacher', 'hod'].includes(user.role)) {
      throw new Error('Only the teacher concerned may submit this appeal.');
    }
    const cleanGrounds = String(grounds || '').trim();
    if (cleanGrounds.length < 20) {
      throw new Error('Write your grounds for appeal (at least 20 characters).');
    }
    if (isSignedIn()) {
      const res = await apiRequest('api/complaints/transition.php', {
        method: 'POST',
        body: JSON.stringify({ id: caseId, action: 'file_appeal', grounds: cleanGrounds })
      });
      if (!res.ok) throw new Error(res.error || 'Could not submit your appeal.');
    }
    const c = getComplaintById(caseId);
    if (c) {
      if (!isDisciplinary(c) || c.assignedTeacher !== user.name) {
        throw new Error('Complaint not found.');
      }
      if (c.status !== 'resolved') {
        throw new Error('You can only appeal after the final decision has been issued and sent to you.');
      }
      if (c.appealDeadlineAt && new Date(c.appealDeadlineAt).getTime() < Date.now()) {
        throw new Error('The 7-day appeal window has closed.');
      }
      file7DayAppeal(caseId, { track: 'disciplinary', grounds: cleanGrounds, appellantRole: user.name || 'Teacher Concerned' });
    }
    const all = getTeacherNotices().map(n => n.caseId === caseId ? { ...n, status: 'president_review' } : n);
    localStorage.setItem(STORAGE_KEYS.TEACHER_NOTICES, JSON.stringify(all));
    return true;
  }

  // 8. University President: Promulgate Final Executive Sanction Decree
  // The President endorses the Council's final penalty. After an appeal the President may set a new one.
  async function promulgatePresidentialDecree(id, decreeData) {
    const complaint = getComplaintById(id);
    if (!complaint) return null;
    let finalPenalty = complaint.council ? complaint.council.finalPenalty : '';
    if (complaint.status === 'president_review' && decreeData && decreeData.appealPenalty) finalPenalty = decreeData.appealPenalty.trim();
    if (!['council_decided', 'president_review'].includes(complaint.status) || !finalPenalty) {
      throw new Error("Record the University Council's decision before the decree.");
    }
    if (isSignedIn()) {
      return runServerTransition(id, 'promulgate_decree', {
        appeal_penalty: (decreeData && decreeData.appealPenalty) ? decreeData.appealPenalty.trim() : undefined,
        decree_text: (decreeData && decreeData.decreeText) ? decreeData.decreeText.trim() : '',
        apply_to_linked: !!(decreeData && decreeData.applyToLinked),
      });
    }
    const note = ((decreeData && decreeData.decreeText) || '').trim();
    const ref = complaint.council ? complaint.council.resolutionRef : '';
    const updated = updateComplaintStatus(id, {
      status: 'resolved',
      finalPenalty,
      presidentialDecree: finalPenalty + (note ? ` — ${note}` : ''),
      adminRemark: `Presidential Decree Promulgated: ${finalPenalty}`,
      timelineEvent: {
        title: 'Presidential Decree Promulgated',
        text: `The President endorsed the final penalty: "${finalPenalty}"${ref ? ` (University Council resolution ${ref})` : ''}. The teacher concerned has been notified of the decision. 7-day appeal window opened.`
      }
    });
    if (isDisciplinary(updated)) notifyTeacherOfDecision(updated, finalPenalty);
    if (decreeData && decreeData.applyToLinked) {
      propagateLinkedDemoAction(id, ['council_decided', 'president_review'], (child) => {
        promulgatePresidentialDecree(child.id, { ...decreeData, applyToLinked: false });
      });
    }
    return updated;
  }

  // 9. University President: Remand to Disciplinary Committee for Re-Hearing
  // Why the President sends a case back (mirrors ComplaintStateMachine::REMAND_REASONS).
  const REMAND_REASONS = {
    not_heard: 'Someone was not heard (the teacher or a key witness)',
    evidence_missed: 'Evidence that was submitted was not considered',
    new_evidence: 'New evidence came up after the hearing',
    penalty_mismatch: 'The penalty does not match the findings',
    procedure_breach: 'A rule of procedure was not followed (e.g. a conflict of interest)',
    other: 'Other'
  };

  // reason = { code, text }: a reason from the list, or 'other' with the President's own words.
  async function remandToDC(id, reason) {
    const code = reason && reason.code;
    const note = String((reason && reason.text) || '').trim();
    if (!REMAND_REASONS[code]) throw new Error('Choose why the case is sent back.');
    if (code === 'other' && note.length < 20) throw new Error('Write the reason in at least 20 characters.');
    if (isSignedIn()) {
      return runServerTransition(id, 'remand_dc', {
        reason_code: code,
        reason_text: note,
        apply_to_linked: !!(reason && reason.applyToLinked),
      });
    }
    const remandReason = code === 'other' ? note : REMAND_REASONS[code] + (note ? `. ${note}` : '');
    const c = getComplaintById(id);
    // The President receives the case only once the University Council has decided.
    if (!c || c.status !== 'council_decided') throw new Error('A case can be sent back only after the University Council has decided.');
    const updated = updateComplaintStatus(id, {
      remandCount: (c.remandCount || 0) + 1,
      status: 'dc_hearing',
      council: null, // a new hearing means a new recommendation for the Council
      remandReason: { code, text: note || null },
      hearingDate: null,
      adminRemark: `Sent back to the Disciplinary Committee by the President: "${remandReason}"`,
      timelineEvent: {
        title: 'Sent Back for a New Hearing',
        text: `The President sent the case back to the Disciplinary Committee for a new hearing. Reason: "${remandReason}". The Committee has 48 hours to set the new hearing date.`
      }
    });
    if (reason && reason.applyToLinked) {
      propagateLinkedDemoAction(id, ['council_decided'], (child) => {
        remandToDC(child.id, { ...reason, applyToLinked: false });
      });
    }
    return updated;
  }

  // 10. Student or Faculty: File 7-Day Statutory Right of Appeal
  async function file7DayAppeal(id, appealData) {
    const grounds = String((appealData && appealData.grounds) || '').trim();
    if (!grounds) {
      throw new Error('State your grounds for appeal.');
    }
    if (isSignedIn()) {
      const res = await apiRequest('api/complaints/appeal.php', {
        method: 'POST',
        body: JSON.stringify({ id, grounds })
      });
      if (!res.ok) throw new Error(res.error || 'Could not file appeal.');
      if (res.complaint) {
        const mapped = normalizeServerComplaint(res.complaint);
        upsertLocalComplaint(mapped);
        return mapped;
      }
      return null;
    }
    const isAcademic = appealData.track === 'academic';
    const targetBody = isAcademic ? 'Vice President for Academic Affairs (VPAA)' : 'University President (Appellate Review)';
    const nextStatus = isAcademic ? 'academic_appeal' : 'president_review';

    return updateComplaintStatus(id, {
      status: nextStatus,
      adminRemark: `7-Day Appeal Filed to ${targetBody}. Grounds: "${appealData.grounds}"`,
      timelineEvent: {
        title: `7-Day Appeal Filed to ${isAcademic ? 'Academic Affairs' : 'President'}`,
        text: `Appealed by ${appealData.appellantRole || 'complainant'}. Grounds of appeal: "${appealData.grounds}". Review board activated.`
      }
    });
  }

  function escalateComplaint(id, reason) {
    return jointReferralToDCandCouncil(id, reason);
  }

  function submitCommitteeDecision(id, decisionData) {
    return submitDcRecommendation(id, decisionData);
  }

  // Who handles an academic complaint: the HoD, or the VPAA when it names this department's HoD.
  function handlerFor(teacherName, department) {
    const t = getAccounts().find(a => a.fullName === teacherName);
    return t && t.role === 'hod' && t.department === department ? 'vpaa' : 'hod';
  }
  function actorTitle() {
    const u = getCurrentUser() || {};
    return u.role === 'vpaa' ? 'the VPAA' : u.role === 'dc' ? 'the Disciplinary Committee' : 'the Head of Department';
  }
  const MIN_FACTS = 30;
  function requireFacts(facts) {
    facts = String(facts || '').trim();
    if (facts.length < MIN_FACTS) throw new Error(`State the facts the decision is based on (at least ${MIN_FACTS} characters). The student reads them.`);
    return facts;
  }

  // "Not upheld" / "Needs identity": fails or cannot be verified anonymously, made in good faith. No warning. Facts are required.
  async function declineComplaint(id, facts, type, applyToLinked) {
    const c = getComplaintById(id);
    const declineType = type || 'not_upheld';
    if (declineType === 'identity_required') {
      if (!c || isDisciplinary(c) || !(c.isIdentitySealed || c.isAnonymous)) {
        throw new Error('Identity-required decline applies only to sealed academic complaints.');
      }
    }
    facts = requireFacts(facts);
    if (isSignedIn()) {
      return runServerTransition(id, 'decline_complaint', {
        facts,
        decline_reason_type: declineType,
        apply_to_linked: !!applyToLinked,
      });
    }
    const updated = updateComplaintStatus(id, {
      status: 'declined',
      declineReason: facts,
      declineReasonType: declineType,
      timelineEvent: {
        title: declineType === 'identity_required'
          ? 'Declined — Student Identity Required to Resolve'
          : `Declined by ${actorTitle()}`,
        text: `Facts: ${facts}`
      }
    });
    if (applyToLinked) {
      propagateLinkedDemoAction(id, ['pending', 'assigned', 'in_progress', 'needs_confirmation', 'dc_intake', 'flagged_investigation'], (child) => {
        if (declineType === 'identity_required' && !(child.isIdentitySealed || child.isAnonymous)) return;
        declineComplaint(child.id, facts, declineType, false);
      });
    }
    return updated;
  }

  // --- RELATED CASE LINKING (PRIMARY + COMPANION CASES) ---
  const STAFF_LINK_ROLES = ['hod', 'vpaa', 'dc', 'president', 'gender'];

  function getLinkedChildren(primaryId, user) {
    const u = user || getCurrentUser();
    if (!u || !STAFF_LINK_ROLES.includes(u.role)) return [];
    const base = getComplaintById(primaryId);
    if (isSignedIn() && base && Array.isArray(base.linkedCases)) {
      return base.linkedCases;
    }
    return getComplaints().filter(c => c.parentCaseId === primaryId && canView(u, c));
  }

  function findRelatedCases(complaintId, user) {
    const u = user || getCurrentUser();
    if (!u || !STAFF_LINK_ROLES.includes(u.role)) return [];
    const base = getComplaintById(complaintId);
    if (!base || !canView(u, base) || base.parentCaseId) return [];
    if (isSignedIn() && Array.isArray(base.relatedCases)) {
      return base.relatedCases;
    }
    const disc = isDisciplinary(base);
    const dept = String(base.department || '').trim().toLowerCase();
    const course = String(base.course || '').trim().toLowerCase();
    const teacher = String(base.assignedTeacher || '').trim().toLowerCase();
    const stuId = String(base.studentId || '').trim().toLowerCase();
    if (!teacher) return [];
    return getComplaints().filter(c => {
      if (c.id === base.id || c.status === 'withdrawn' || c.parentCaseId) return false;
      if (!canView(u, c)) return false;
      if (isDisciplinary(c) !== disc) return false;
      if (String(c.department || '').trim().toLowerCase() !== dept) return false;
      if (!disc && String(c.course || '').trim().toLowerCase() !== course) return false;
      if (String(c.assignedTeacher || '').trim().toLowerCase() !== teacher) return false;
      if (stuId && String(c.studentId || '').trim().toLowerCase() === stuId) return false;
      return true;
    });
  }

  function assertCanManageDemoLinking(c, u) {
    if (!u) throw new Error('Sign in required.');
    if (u.role !== 'student' && c.assignedTeacher && c.assignedTeacher === u.name) {
      throw new Error('You cannot link or unlink a complaint about yourself.');
    }
    if (isDisciplinary(c)) {
      if (u.role !== 'dc') throw new Error('Only the Disciplinary Committee can link or unlink disciplinary complaints.');
      return;
    }
    const handler = c.handlerRole || 'hod';
    if (!['hod', 'vpaa'].includes(u.role) || handler !== u.role) {
      throw new Error('Only the assigned department handler (HoD or VPAA) can link or unlink academic complaints.');
    }
  }

  async function linkToPrimaryCase(childId, primaryId) {
    const u = getCurrentUser();
    if (!childId || !primaryId || childId === primaryId) {
      throw new Error('Choose a different complaint as the primary case.');
    }
    if (isSignedIn()) {
      const res = await apiRequest('api/complaints/link.php', {
        method: 'POST',
        body: JSON.stringify({ action: 'link', child_id: childId, primary_id: primaryId })
      });
      if (!res.ok) throw new Error(res.error || 'Could not link complaint.');
      await syncComplaint(primaryId);
      return getComplaintById(childId);
    }
    const child = getComplaintById(childId);
    const primary = getComplaintById(primaryId);
    if (!child || !primary || !canView(u, child) || !canView(u, primary)) {
      throw new Error('Complaint not found.');
    }
    assertCanManageDemoLinking(child, u);
    assertCanManageDemoLinking(primary, u);
    if (isDisciplinary(child) !== isDisciplinary(primary)) {
      throw new Error('Only complaints on the same track can be linked.');
    }
    if (child.status === 'withdrawn' || primary.status === 'withdrawn') {
      throw new Error('Withdrawn complaints cannot be linked.');
    }
    if (primary.parentCaseId) {
      throw new Error(`Case ${primaryId} is already linked under ${primary.parentCaseId}.`);
    }
    if (getLinkedChildren(child.id, u).length > 0) {
      throw new Error('Unlink companion cases from this complaint before linking it under another primary case.');
    }
    const tA = String(child.assignedTeacher || '').trim().toLowerCase();
    const tB = String(primary.assignedTeacher || '').trim().toLowerCase();
    if (tA && tB && tA !== tB) {
      throw new Error('Both complaints must concern the same teacher to be linked.');
    }
    updateComplaintStatus(child.id, {
      parentCaseId: primary.id,
      timelineEvent: {
        title: 'Linked to Primary Case',
        text: `Linked as a companion case under primary case ${primary.id} by ${u.name || u.role}.`
      }
    });
    updateComplaintStatus(primary.id, {
      timelineEvent: {
        title: 'Companion Case Linked',
        text: `Companion case ${child.id} was linked under this primary case by ${u.name || u.role}.`
      }
    });
    return getComplaintById(child.id);
  }

  async function unlinkFromPrimaryCase(childId) {
    const u = getCurrentUser();
    if (isSignedIn()) {
      const res = await apiRequest('api/complaints/link.php', {
        method: 'POST',
        body: JSON.stringify({ action: 'unlink', child_id: childId })
      });
      if (!res.ok) throw new Error(res.error || 'Could not unlink complaint.');
      await syncComplaint(childId);
      return getComplaintById(childId);
    }
    const child = getComplaintById(childId);
    if (!child || !canView(u, child)) throw new Error('Complaint not found.');
    assertCanManageDemoLinking(child, u);
    const oldPrimary = child.parentCaseId;
    if (!oldPrimary) throw new Error('This complaint is not linked to a primary case.');
    updateComplaintStatus(child.id, {
      parentCaseId: null,
      timelineEvent: {
        title: 'Unlinked from Primary Case',
        text: `Unlinked from primary case ${oldPrimary} by ${u.name || u.role}.`
      }
    });
    if (getComplaintById(oldPrimary)) {
      updateComplaintStatus(oldPrimary, {
        timelineEvent: {
          title: 'Companion Case Unlinked',
          text: `Companion case ${child.id} was unlinked from this primary case by ${u.name || u.role}.`
        }
      });
    }
    return getComplaintById(child.id);
  }

  function propagateLinkedDemoAction(primaryId, eligibleStatuses, fn) {
    const u = getCurrentUser();
    const children = getLinkedChildren(primaryId, u);
    let applied = 0;
    children.forEach(child => {
      if (child.status === 'withdrawn') return;
      if (eligibleStatuses && !eligibleStatuses.includes(child.status)) return;
      try {
        fn(child);
        applied++;
      } catch (e) {
        // Skip incompatible child state
      }
    });
    return applied;
  }

  // "False complaint": the student knew it was untrue. Needs written facts (staff proof is optional);
  // gives a warning that counts only after the 7-day appeal to the VPAA, and stops counting after one academic year.
  async function markFalseComplaint(id, facts, proofAttachmentId = null) {
    const c = getComplaintById(id);
    if (!c || isDisciplinary(c)) throw new Error('A disciplinary complaint is decided by the Disciplinary Committee.');
    facts = requireFacts(facts);
    if (isSignedIn()) {
      let proofId = proofAttachmentId;
      if (!proofId && Array.isArray(c.attachments)) {
        const staffAtt = c.attachments.find(a => a.uploader_role !== 'student');
        if (staffAtt && staffAtt.id) proofId = staffAtt.id;
      }
      return runServerTransition(id, 'mark_false_complaint', {
        facts,
        proof_attachment_id: proofId || '',
      });
    }
    const issued = new Date();
    const proofText = c.teacherAttachment ? ` Proof attached: ${c.teacherAttachment}.` : '';
    return updateComplaintStatus(id, {
      status: 'declined',
      declineReason: facts,
      declineReasonType: 'false_complaint',
      falseWarning: { status: 'pending_appeal', issuedOn: issued.toISOString().split('T')[0],
        appealBy: new Date(issued.getTime() + 7 * 86400000).toISOString().split('T')[0], proof: c.teacherAttachment || null },
      timelineEvent: {
        title: 'Found to Be a False Complaint',
        text: `Facts: ${facts}${proofText} The student has been given a warning and may appeal to the VPAA within 7 days.`
      }
    });
  }

  // Student: withdraw an academic complaint before it closes. Never on the disciplinary track.
  async function withdrawComplaint(id, reason) {
    const c = getComplaintById(id);
    const user = getCurrentUser();
    if (!canWithdraw(user, c)) {
      throw new Error(c && isDisciplinary(c)
        ? 'Disciplinary complaints cannot be withdrawn.'
        : 'This complaint can no longer be withdrawn.');
    }
    const why = (reason || '').trim();
    if (isSignedIn()) {
      return runServerTransition(id, 'withdraw', { reason: why });
    }
    return updateComplaintStatus(id, {
      status: 'withdrawn',
      adminRemark: `Withdrawn by the student${why ? `: "${why}"` : '.'}`,
      timelineEvent: {
        title: 'Withdrawn by Student',
        text: why ? `The student withdrew the complaint. Reason: "${why}"` : 'The student withdrew the complaint.'
      }
    });
  }

  async function editComplaint(id, updates) {
    if (isSignedIn()) {
      const res = await postJson('api/complaints/update.php', {
        id,
        department: updates.department,
        course: updates.course,
        category: updates.category,
        urgency: updates.urgency,
        title: updates.title,
        message: updates.message,
        incident_date: updates.incidentDate,
        attachment_name: updates.attachmentName,
        teacher_name: updates.teacherName,
        is_identity_sealed: updates.isIdentitySealed,
      });
      if (!res.ok) throw new Error(res.error || 'Could not update complaint.');
      if (res.complaint) {
        const mapped = normalizeServerComplaint(res.complaint);
        upsertLocalComplaint(mapped);
        return mapped;
      }
      return null;
    }
    const list = getComplaints();
    const idx = list.findIndex(c => c.id === id);
    if (idx === -1) return null;
    const item = list[idx];
    if (item.status !== 'pending') {
      throw new Error('Complaints can only be edited while in Pending status.');
    }
    for (const k of ['title', 'message', 'course', 'department', 'category', 'severity', 'urgency', 'incidentDate']) {
      if (updates[k]) item[k] = updates[k];
    }
    // The track is fixed at filing; an edit never moves a case between tracks.
    if (updates.teacherName !== undefined) item.assignedTeacher = (updates.teacherName || '').trim() || null;
    if (updates.attachmentName !== undefined) item.attachmentName = updates.attachmentName;
    if (updates.isIdentitySealed !== undefined) {
      item.isIdentitySealed = !!updates.isIdentitySealed;
      item.isAnonymous = !!updates.isIdentitySealed;
    }

    item.timeline.push({
      time: nowStamp(),
      title: 'Edited by Student',
      text: 'Student updated complaint details during pending triage window.'
    });

    list[idx] = item;
    saveComplaints(list);
    return item;
  }

  function getDisplayStatus(status, userRole) {
    if (userRole === 'student') {
      if (status === 'needs_confirmation' || status === 'assigned') return 'in_progress';
      if (status === 'dc_intake' || status === 'joint_docket' || status === 'dc_hearing' || status === 'gender_triaged') return 'escalated';
      if (status === 'sanction_recommended' || status === 'council_decided' || status === 'president_review') return 'escalated';
      if (status === 'academic_appeal') return 'in_progress';
    }
    return status;
  }

  // What people see. Internal status keys never change; only these words do (decided 6 Dec 2026).
  // Students see what is happening to their complaint; staff see what needs doing.
  const STATUS_LABELS = {
    student: {
      pending: 'Received', assigned: 'With your teacher', in_progress: 'With your teacher',
      needs_confirmation: 'With Department Head',
      dc_intake: 'Received by Committee', joint_docket: 'With the Disciplinary Committee',
      dc_hearing: 'Hearing in progress', escalated: 'With the Disciplinary Committee', committee_review: 'With the Disciplinary Committee',
      flagged_investigation: 'With the Disciplinary Committee', gender_triaged: 'With the Disciplinary Committee',
      sanction_recommended: 'With the University Council', council_decided: "Waiting for the President's decision",
      academic_appeal: 'Appeal with Academic Affairs', president_review: 'Appeal with the President',
      resolved: 'Resolved', declined: 'Not taken forward', withdrawn: 'Withdrawn by you'
    },
    staff: {
      pending: 'New — needs review', assigned: 'With teacher', in_progress: 'With teacher',
      needs_confirmation: 'Teacher replied — needs approval',
      dc_intake: 'New case', joint_docket: 'New case', dc_hearing: 'Hearing', escalated: 'Hearing', committee_review: 'Hearing',
      flagged_investigation: 'Flagged to check', gender_triaged: 'New case',
      sanction_recommended: 'Waiting for Council decision', council_decided: 'Waiting for final approval',
      academic_appeal: 'Appeal with Academic Affairs', president_review: 'Appeal with the President',
      resolved: 'Closed', declined: 'Declined', withdrawn: 'Withdrawn'
    }
  };

  const CONDUCT_STATUS_LABELS = {
    student: {
      open: 'With Disciplinary Committee',
      decided: 'Decision recorded — 7 days to appeal',
      appealed: 'Appeal with the President',
      upheld: 'Appeal decision: upheld',
      changed: 'Appeal decision: penalty changed',
      overturned: 'Appeal decision: overturned',
      pending_appeal: 'Warning — 7 days to appeal',
      under_appeal: 'Warning under appeal',
      confirmed: 'Confirmed active warning',
      expired: 'Expired warning'
    },
    staff: {
      open: 'Needs DC penalty',
      decided: 'Penalty recorded (appeal window)',
      appealed: 'Appeal waiting for President',
      upheld: 'Penalty upheld',
      changed: 'Penalty changed on appeal',
      overturned: 'Penalty overturned on appeal',
      pending_appeal: 'Pending appeal window',
      under_appeal: 'Under appeal',
      confirmed: 'Confirmed warning',
      expired: 'Expired warning'
    }
  };

  function getStatusLabel(status, userRole) {
    const conductSet = userRole === 'student' ? CONDUCT_STATUS_LABELS.student : CONDUCT_STATUS_LABELS.staff;
    if (conductSet[status]) return conductSet[status];
    const set = userRole === 'student' ? STATUS_LABELS.student : STATUS_LABELS.staff;
    return set[status] || status.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
  }

  // Role keys were renamed: admin -> hod (5 Dec 2026); committee -> asdc -> dc (6 Dec 2026,
  // the Disciplinary Committee now handles staff and students).
  // Old names are still accepted (a browser may hold a saved session) but never stored.
  const LEGACY_ROLES = { admin: 'hod', committee: 'dc', asdc: 'dc' };
  function normalizeRole(role) {
    return LEGACY_ROLES[role] || role;
  }

  function normalizeUserShape(user) {
    if (!user || typeof user !== 'object') return null;
    const role = normalizeRole(user.role);
    const out = { ...user, role };
    if (!out.studentId && role === 'student' && out.institutional_id) {
      out.studentId = out.institutional_id;
    }
    return out;
  }

  function getCurrentUser() {
    if (!isSignedIn()) {
      if (localStorage.getItem(STORAGE_KEYS.USER)) {
        localStorage.removeItem(STORAGE_KEYS.USER);
      }
      return null;
    }
    const raw = localStorage.getItem(STORAGE_KEYS.USER);
    if (!raw) return null;
    try {
      const parsed = JSON.parse(raw);
      const user = normalizeUserShape(parsed);
      if (user && (user.role !== parsed.role || user.studentId !== parsed.studentId)) {
        localStorage.setItem(STORAGE_KEYS.USER, JSON.stringify(user));
      }
      return user;
    } catch (e) {
      return null;
    }
  }

  function setCurrentUser(user) {
    if (!user) {
      localStorage.removeItem(STORAGE_KEYS.USER);
    } else {
      localStorage.setItem(STORAGE_KEYS.USER, JSON.stringify(normalizeUserShape(user)));
    }
  }

  // ---------------------------------------------------------------------------
  // Signing in
  //
  // A session is what the server gave us when the person proved who they are: a token
  // with a short life, a refresh token, and the profile the server read from its own
  // records. The role here is only for showing the right screens; every answer the API
  // gives is decided by the token, so editing this in the browser gains nothing.
  // ---------------------------------------------------------------------------

  function getSession() {
    try {
      const raw = localStorage.getItem(STORAGE_KEYS.SESSION);
      if (!raw) return null;
      const session = JSON.parse(raw);
      return session && session.access_token ? session : null;
    } catch (_) {
      return null;
    }
  }

  function clearCachedComplaints() {
    localStorage.removeItem(STORAGE_KEYS.COMPLAINTS);
    localStorage.removeItem(STORAGE_KEYS.CONDUCT_CASES);
    localStorage.removeItem(STORAGE_KEYS.WARNINGS);
    localStorage.removeItem(STORAGE_KEYS.DATA_SOURCE);
    localStorage.removeItem(STORAGE_KEYS.TEACHER_NOTICES);
  }

  function setSession(session, user) {
    if (!session) {
      localStorage.removeItem(STORAGE_KEYS.SESSION);
      clearCachedComplaints();
      return;
    }
    clearCachedComplaints();
    localStorage.setItem(STORAGE_KEYS.SESSION, JSON.stringify(session));
    if (user) setCurrentUser(normalizeUserShape(user));
  }

  function isSignedIn() {
    return getSession() !== null;
  }

  // Tokens last about an hour. Swap one for a fresh pair shortly before it runs out, so a
  // long sitting with a case file does not end in a lost draft.
  async function freshAccessToken() {
    const session = getSession();
    if (!session) return null;
    if ((session.expires_at || 0) - 60 > Math.floor(Date.now() / 1000)) {
      return session.access_token;
    }
    if (!session.refresh_token) return null;

    try {
      const resp = await fetch('api/auth/refresh.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ refresh_token: session.refresh_token })
      });
      const data = await resp.json().catch(() => ({}));
      if (resp.ok && data.ok && data.session) {
        setSession(data.session, data.user);
        return data.session.access_token;
      }
    } catch (_) { /* offline: fall through and let the call fail normally */ }

    // The refresh token is spent or withdrawn, so this person is signed out.
    setSession(null);
    setCurrentUser(null);
    return null;
  }

  // Accounts as the server knows them. The demo screens keep their own list in this
  // browser; this one is the real register, and the only one activation codes work against.
  async function fetchAccounts() {
    return apiRequest('api/admin/accounts.php', { method: 'GET' });
  }

  function createAccountOnServer({ fullName, staffId, email, role, department }) {
    return postJson('api/admin/accounts.php', {
      action: 'create', full_name: fullName, institutional_id: staffId, email: email || '', role, department
    });
  }
  const changeRoleOnServer = (id, role, reason) => postJson('api/admin/accounts.php', { action: 'change_role', id, role, reason });
  const setActiveOnServer = (id, active, reason) => postJson('api/admin/accounts.php', { action: 'set_active', id, active: !!active, reason });
  const updateAccountEmailOnServer = (id, email) => postJson('api/admin/accounts.php', { action: 'update_email', id, email });
  const issueActivationCode = (profileId, delivery) => postJson('api/auth/issue_code.php', { profile_id: profileId, delivery });
  const issueTemporaryPassword = (profileId, delivery) => postJson('api/auth/issue_password.php', { profile_id: profileId, delivery });

  async function fetchCurrentSemesterOnServer() {
    const res = await apiRequest('api/admin/settings.php', { method: 'GET' });
    if (res.ok && res.current_semester) {
      writeStore(ADMIN_KEYS.SEMESTER, String(res.current_semester).trim());
    }
    return res;
  }

  async function saveCurrentSemesterOnServer(sem) {
    const clean = String(sem || '').trim();
    assertSemester(clean);
    const res = await postJson('api/admin/settings.php', { current_semester: clean });
    if (!res.ok) {
      throw new Error(res.error || 'Could not save current semester.');
    }
    writeStore(ADMIN_KEYS.SEMESTER, String(res.current_semester || clean).trim());
    return res;
  }

  function validatePasswordPolicy(password, institutionalId = '') {
    const p = String(password || '');
    const checks = {
      length: p.length >= 8,
      number: /[0-9]/.test(p),
      upper: /[A-Z]/.test(p),
      special: /[^a-zA-Z0-9]/.test(p),
    };
    const tooLong = p.length > 200;
    const pFlat = p.replace(/[^a-zA-Z0-9]/g, '').toLowerCase();
    const idFlat = String(institutionalId || '').replace(/[^a-zA-Z0-9]/g, '').toLowerCase();
    const matchesId = !!(pFlat && idFlat && pFlat === idFlat);
    let reason = '';
    if (!checks.length || !checks.number || !checks.upper || !checks.special) {
      reason = 'Password must be at least 8 characters with a number, a capital letter, and a special character.';
    } else if (tooLong) {
      reason = 'That password is too long (maximum 200 characters).';
    } else if (matchesId) {
      reason = 'Choose something harder to guess than your ID.';
    }
    return {
      valid: !tooLong && !matchesId && checks.length && checks.number && checks.upper && checks.special,
      tooLong,
      matchesId,
      reason,
      checks,
    };
  }

  async function signIn(institutionalId, password) {
    const res = await apiRequest('api/auth/login.php', {
      method: 'POST',
      body: JSON.stringify({ institutional_id: institutionalId, password })
    });
    if (res.ok && res.session) setSession(res.session, res.user);
    return res;
  }

  async function changePassword(newPassword, currentPassword) {
    const payload = { new_password: newPassword };
    if (currentPassword) payload.current_password = currentPassword;
    const res = await apiRequest('api/auth/change_password.php', {
      method: 'POST',
      body: JSON.stringify(payload)
    });
    if (res.ok) {
      if (res.session) {
        setSession(res.session, res.user);
      } else if (res.user) {
        setCurrentUser({ ...res.user, role: normalizeRole(res.user.role) });
      }
    }
    return res;
  }

  async function activateAccount(institutionalId, code, password) {
    const res = await apiRequest('api/auth/activate.php', {
      method: 'POST',
      body: JSON.stringify({ institutional_id: institutionalId, code, password })
    });
    if (res.ok && res.session) setSession(res.session, res.user);
    return res;
  }

  async function forgotPassword(institutionalId) {
    return apiRequest('api/auth/forgot_password.php', {
      method: 'POST',
      body: JSON.stringify({ institutional_id: institutionalId })
    });
  }

  async function resetPassword(institutionalId, code, newPassword) {
    const res = await apiRequest('api/auth/reset_password.php', {
      method: 'POST',
      body: JSON.stringify({ institutional_id: institutionalId, code, new_password: newPassword })
    });
    if (res.ok && res.session) setSession(res.session, res.user);
    return res;
  }

  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;',
    }[ch]));
  }

  function openDialog({
    title = 'Notice',
    message = '',
    hasInput = false,
    inputType = 'text',
    label = '',
    placeholder = '',
    defaultValue = '',
    min = '',
    max = '',
    minLength = 0,
    maxLength = 0,
    validator = null,
    required = false,
    checkboxLabel = '',
    checkboxDefault = false,
    confirmLabel = 'Confirm',
    cancelLabel = 'Cancel',
    showCancel = true,
    tone = 'primary',
  } = {}) {
    return new Promise((resolve) => {
      const prevFocus = document.activeElement;
      const uid = 'cmsDlg_' + Math.random().toString(36).slice(2, 8);
      const backdrop = document.createElement('div');
      backdrop.className = 'cms-dialog-backdrop';
      backdrop.setAttribute('role', 'presentation');

      const btnClass = tone === 'danger' ? 'btn btn-danger' : 'btn btn-primary';
      const closeSvg = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

      let inputHtml = '';
      if (hasInput) {
        const labelHtml = label
          ? `<label for="${uid}_input">${escapeHtml(label)}${required ? ' <span class="required" aria-hidden="true">*</span>' : ''}</label>`
          : '';
        const maxLenAttr = maxLength > 0 ? ` maxlength="${Number(maxLength)}"` : '';
        const minLenAttr = minLength > 0 ? ` minlength="${Number(minLength)}"` : '';
        const fieldHtml = inputType === 'textarea'
          ? `<textarea id="${uid}_input"${minLenAttr}${maxLenAttr} placeholder="${escapeHtml(placeholder)}">${escapeHtml(defaultValue)}</textarea>`
          : `<input id="${uid}_input" type="${escapeHtml(inputType)}" value="${escapeHtml(defaultValue)}"${min ? ` min="${escapeHtml(min)}"` : ''}${max ? ` max="${escapeHtml(max)}"` : ''}${minLenAttr}${maxLenAttr} placeholder="${escapeHtml(placeholder)}">`;
        inputHtml = `<div class="cms-dialog-field">${labelHtml}${fieldHtml}</div>`;
      }

      const checkHtml = checkboxLabel
        ? `<label class="cms-dialog-check"><input type="checkbox" id="${uid}_check" ${checkboxDefault ? 'checked' : ''}><span>${escapeHtml(checkboxLabel)}</span></label>`
        : '';

      backdrop.innerHTML = `
        <div class="cms-dialog" role="dialog" aria-modal="true" aria-labelledby="${uid}_title"${message ? ` aria-describedby="${uid}_desc"` : ''}>
          <div class="cms-dialog-header">
            <h2 class="cms-dialog-title" id="${uid}_title">${escapeHtml(title)}</h2>
            ${showCancel ? `<button type="button" class="cms-dialog-close" data-dlg-cancel aria-label="Close dialog">${closeSvg}</button>` : ''}
          </div>
          ${message ? `<p class="cms-dialog-message" id="${uid}_desc">${escapeHtml(message)}</p>` : ''}
          <p class="cms-dialog-error" id="${uid}_err" role="alert" hidden></p>
          <form id="${uid}_form" novalidate>
            ${inputHtml}
            ${checkHtml}
            <div class="cms-dialog-actions">
              ${showCancel ? `<button type="button" class="btn btn-secondary" data-dlg-cancel>${escapeHtml(cancelLabel)}</button>` : ''}
              <button type="submit" class="${btnClass}" id="${uid}_ok">${escapeHtml(confirmLabel)}</button>
            </div>
          </form>
        </div>
      `;

      document.body.appendChild(backdrop);

      const form = document.getElementById(`${uid}_form`);
      const inputEl = document.getElementById(`${uid}_input`);
      const checkEl = document.getElementById(`${uid}_check`);
      const errEl = document.getElementById(`${uid}_err`);
      const okBtn = document.getElementById(`${uid}_ok`);

      let closed = false;
      function finish(result) {
        if (closed) return;
        closed = true;
        document.removeEventListener('keydown', onKeyDown, true);
        backdrop.remove();
        if (prevFocus && typeof prevFocus.focus === 'function') {
          try { prevFocus.focus(); } catch (_) {}
        }
        resolve(result);
      }

      function onKeyDown(e) {
        if (e.key === 'Escape') {
          e.preventDefault();
          finish(null);
        }
      }
      document.addEventListener('keydown', onKeyDown, true);

      backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) finish(null);
      });
      backdrop.querySelectorAll('[data-dlg-cancel]').forEach((btn) => {
        btn.addEventListener('click', () => finish(null));
      });

      form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (hasInput) {
          const val = String(inputEl.value || '').trim();
          let errMsg = '';
          if (required && !val) {
            errMsg = 'Please enter a value before continuing.';
          } else if (val && minLength > 0 && val.length < minLength) {
            errMsg = `Enter at least ${minLength} characters.`;
          } else if (val && maxLength > 0 && val.length > maxLength) {
            errMsg = `Cannot exceed ${maxLength} characters.`;
          } else if (val && inputType === 'date') {
            if (!/^\d{4}-\d{2}-\d{2}$/.test(val)) {
              errMsg = 'Enter a valid date (YYYY-MM-DD).';
            } else if (min && val < min) {
              errMsg = `Date cannot be earlier than ${min}.`;
            } else if (max && val > max) {
              errMsg = `Date cannot be later than ${max}.`;
            }
          } else if (typeof validator === 'function') {
            errMsg = validator(val) || '';
          }
          if (errMsg) {
            errEl.textContent = errMsg;
            errEl.hidden = false;
            inputEl.focus();
            return;
          }
          finish({ value: val, checked: !!(checkEl && checkEl.checked) });
          return;
        }
        finish({ value: '', checked: !!(checkEl && checkEl.checked) });
      });

      setTimeout(() => {
        if (inputEl) {
          inputEl.focus();
          if (typeof inputEl.select === 'function' && inputType !== 'date') inputEl.select();
        } else if (okBtn) {
          okBtn.focus();
        }
      }, 20);
    });
  }

  async function alertDialog(opts) {
    const cfg = typeof opts === 'string' ? { message: opts } : (opts || {});
    await openDialog({
      title: cfg.title || 'Notice',
      message: cfg.message || '',
      confirmLabel: cfg.okLabel || 'OK',
      showCancel: false,
      tone: cfg.tone || 'primary',
    });
  }

  async function confirmDialog(opts) {
    const cfg = typeof opts === 'string' ? { message: opts } : (opts || {});
    const res = await openDialog({
      title: cfg.title || 'Confirm action',
      message: cfg.message || '',
      confirmLabel: cfg.confirmLabel || 'Confirm',
      cancelLabel: cfg.cancelLabel || 'Cancel',
      showCancel: true,
      tone: cfg.tone || 'primary',
    });
    return res !== null;
  }

  async function promptDialog(opts) {
    const cfg = opts || {};
    const res = await openDialog({
      hasInput: true,
      title: cfg.title || 'Enter details',
      message: cfg.message || '',
      label: cfg.label || '',
      placeholder: cfg.placeholder || '',
      defaultValue: cfg.defaultValue ?? '',
      min: cfg.min ?? '',
      max: cfg.max ?? '',
      minLength: cfg.minLength ?? 0,
      maxLength: cfg.maxLength ?? 0,
      validator: cfg.validator || null,
      inputType: cfg.inputType || 'text',
      required: cfg.required !== false,
      confirmLabel: cfg.confirmLabel || 'Submit',
      cancelLabel: cfg.cancelLabel || 'Cancel',
      showCancel: true,
      tone: cfg.tone || 'primary',
    });
    return res ? res.value : null;
  }

  async function formDialog(opts) {
    const cfg = opts || {};
    return openDialog({
      hasInput: cfg.hasInput !== false,
      title: cfg.title || 'Enter details',
      message: cfg.message || '',
      label: cfg.label || '',
      placeholder: cfg.placeholder || '',
      defaultValue: cfg.defaultValue ?? '',
      min: cfg.min ?? '',
      max: cfg.max ?? '',
      minLength: cfg.minLength ?? 0,
      maxLength: cfg.maxLength ?? 0,
      validator: cfg.validator || null,
      inputType: cfg.inputType || 'text',
      required: !!cfg.required,
      checkboxLabel: cfg.checkboxLabel || '',
      checkboxDefault: !!cfg.checkboxDefault,
      confirmLabel: cfg.confirmLabel || 'Confirm',
      cancelLabel: cfg.cancelLabel || 'Cancel',
      showCancel: true,
      tone: cfg.tone || 'primary',
    });
  }

  function showPasswordChangeModal({ forced = true, currentPassword = '', onSuccess } = {}) {
    if (document.getElementById('forcePwdModalOverlay')) return;

    if (!document.getElementById('forcePwdModalStyles')) {
      const style = document.createElement('style');
      style.id = 'forcePwdModalStyles';
      style.textContent = `
        .force-pwd-overlay {
          position: fixed; inset: 0; z-index: 10000;
          background: rgba(15, 23, 42, 0.72);
          backdrop-filter: blur(4px);
          display: flex; align-items: center; justify-content: center;
          padding: 16px;
        }
        .force-pwd-dialog {
          background: var(--surface, #ffffff);
          color: var(--text-primary, #0f172a);
          border: 1px solid var(--border-color, #e2e8f0);
          border-radius: 14px;
          box-shadow: 0 24px 48px rgba(0, 0, 0, 0.25);
          width: 100%; max-width: 440px;
          padding: 28px;
          max-height: 92vh; overflow-y: auto;
        }
        .force-pwd-header {
          display: flex; align-items: flex-start; justify-content: space-between; gap: 12px;
        }
        .force-pwd-dialog h2 {
          margin: 0 0 6px; font-size: 1.25rem; font-family: var(--font-serif, serif);
        }
        .force-pwd-rules {
          list-style: none; padding: 10px 12px; margin: 10px 0 16px;
          background: var(--surface-alt, #f8fafc);
          border: 1px solid var(--border-color, #e2e8f0);
          border-radius: 8px; font-size: 0.85rem;
          display: flex; flex-direction: column; gap: 5px;
        }
        .force-pwd-rules li { display: flex; align-items: center; gap: 8px; color: var(--text-muted, #64748b); }
        .force-pwd-rules li.is-met { color: #15803d; font-weight: 600; }
        .force-pwd-rules li::before { content: '○'; font-size: 0.85em; }
        .force-pwd-rules li.is-met::before { content: '✓'; }
        .force-pwd-pwd-wrap { position: relative; display: flex; align-items: center; }
        .force-pwd-pwd-wrap input { width: 100%; padding-right: 42px; }
        .force-pwd-eye {
          position: absolute; right: 8px; top: 50%; transform: translateY(-50%);
          background: transparent; border: none; color: var(--text-muted, #64748b);
          cursor: pointer; padding: 5px; display: inline-flex; align-items: center;
        }
      `;
      document.head.appendChild(style);
    }

    const user = getCurrentUser();
    const overlay = document.createElement('div');
    overlay.id = 'forcePwdModalOverlay';
    overlay.className = 'force-pwd-overlay';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-labelledby', 'forcePwdTitle');

    const eyeOpen = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
    const eyeOff = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>';
    const closeSvg = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

    const titleText = forced ? 'Change your temporary password' : 'Change your password';
    const descText = forced
      ? 'For better security, you must replace your temporary password before continuing.'
      : 'Enter your current password and choose a strong new password.';
    const currentFieldHtml = forced ? '' : `
      <div class="form-group">
        <label for="forceCurrentPwd">Current password <span class="required" aria-hidden="true">*</span></label>
        <div class="force-pwd-pwd-wrap">
          <input type="password" id="forceCurrentPwd" autocomplete="current-password" required>
          <button type="button" class="force-pwd-eye" data-pwd-target="forceCurrentPwd" aria-label="Show password">${eyeOpen}</button>
        </div>
      </div>
    `;

    overlay.innerHTML = `
      <div class="force-pwd-dialog">
        <div class="force-pwd-header">
          <h2 id="forcePwdTitle">${titleText}</h2>
          ${forced ? '' : `<button type="button" class="cms-dialog-close" id="forcePwdCloseBtn" aria-label="Close dialog">${closeSvg}</button>`}
        </div>
        <p style="margin: 0 0 14px; color: var(--text-muted, #64748b); font-size: 0.92rem;">
          ${user ? `Signed in as <strong>${escapeHtml(user.name)}</strong> (${escapeHtml(user.institutional_id || user.staffId || user.studentId || '')}). ` : ''}
          ${descText}
        </p>
        <p class="auth-error" id="forcePwdError" role="alert" style="margin-bottom: 12px;"></p>
        <form id="forcePwdForm" novalidate>
          ${currentFieldHtml}
          <div class="form-group">
            <label for="forceNewPwd">New password <span class="required" aria-hidden="true">*</span></label>
            <div class="force-pwd-pwd-wrap">
              <input type="password" id="forceNewPwd" autocomplete="new-password" required minlength="8" maxlength="200">
              <button type="button" class="force-pwd-eye" data-pwd-target="forceNewPwd" aria-label="Show password">${eyeOpen}</button>
            </div>
          </div>
          <ul class="force-pwd-rules" id="forcePwdRules" aria-live="polite">
            <li data-rule="length">Minimum 8 characters</li>
            <li data-rule="number">At least 1 number (0-9)</li>
            <li data-rule="upper">At least 1 capital letter (A-Z)</li>
            <li data-rule="special">At least 1 special character (!@#$%^&* etc.)</li>
          </ul>
          <div class="form-group">
            <label for="forceConfirmPwd">Confirm new password <span class="required" aria-hidden="true">*</span></label>
            <div class="force-pwd-pwd-wrap">
              <input type="password" id="forceConfirmPwd" autocomplete="new-password" required minlength="8" maxlength="200">
              <button type="button" class="force-pwd-eye" data-pwd-target="forceConfirmPwd" aria-label="Show password">${eyeOpen}</button>
            </div>
          </div>
          <button type="submit" class="btn btn-primary" id="forcePwdSubmit" style="width: 100%; margin-top: 6px;">${forced ? 'Save new password &amp; continue' : 'Update password'}</button>
        </form>
        <div style="text-align: center; margin-top: 14px;">
          ${forced
            ? '<button type="button" class="link-button" id="forcePwdLogout" style="font-size: 0.85rem;">Sign out and use another account</button>'
            : '<button type="button" class="link-button" id="forcePwdCancelBtn" style="font-size: 0.85rem;">Cancel</button>'}
        </div>
      </div>
    `;
    document.body.appendChild(overlay);

    const currentInput = document.getElementById('forceCurrentPwd');
    const newInput = document.getElementById('forceNewPwd');
    const confirmInput = document.getElementById('forceConfirmPwd');
    const errEl = document.getElementById('forcePwdError');
    const submitBtn = document.getElementById('forcePwdSubmit');
    const rulesList = document.getElementById('forcePwdRules');

    function closeModal() {
      document.removeEventListener('keydown', onEscape, true);
      overlay.remove();
    }
    function onEscape(e) {
      if (!forced && e.key === 'Escape') {
        e.preventDefault();
        closeModal();
      }
    }
    if (!forced) {
      document.addEventListener('keydown', onEscape, true);
      overlay.addEventListener('click', (e) => {
        if (e.target === overlay) closeModal();
      });
      const closeBtn = document.getElementById('forcePwdCloseBtn');
      const cancelBtn = document.getElementById('forcePwdCancelBtn');
      if (closeBtn) closeBtn.addEventListener('click', closeModal);
      if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    }

    overlay.querySelectorAll('.force-pwd-eye').forEach(btn => {
      btn.addEventListener('click', () => {
        const target = document.getElementById(btn.dataset.pwdTarget);
        const hidden = target.type === 'password';
        target.type = hidden ? 'text' : 'password';
        btn.innerHTML = hidden ? eyeOff : eyeOpen;
        btn.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
      });
    });

    function updateRules() {
      const { checks } = validatePasswordPolicy(newInput.value);
      Object.keys(checks).forEach(key => {
        const li = rulesList.querySelector(`[data-rule="${key}"]`);
        if (li) li.classList.toggle('is-met', checks[key]);
      });
    }
    newInput.addEventListener('input', updateRules);

    const logoutBtn = document.getElementById('forcePwdLogout');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', () => {
        closeModal();
        logout();
      });
    }

    document.getElementById('forcePwdForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      errEl.textContent = '';
      errEl.classList.remove('is-shown');

      const curPwd = forced ? currentPassword : (currentInput ? currentInput.value : '');
      const pwd = newInput.value;
      const confirm = confirmInput.value;

      if (!forced && !curPwd) {
        errEl.textContent = 'Enter your current password.';
        errEl.classList.add('is-shown');
        if (currentInput) currentInput.focus();
        return;
      }
      const policy = validatePasswordPolicy(pwd, user ? (user.institutional_id || user.staffId || user.studentId || '') : '');
      if (!policy.valid) {
        errEl.textContent = policy.reason || 'Password must be at least 8 characters with a number, a capital letter, and a special character.';
        errEl.classList.add('is-shown');
        return;
      }
      if (pwd !== confirm) {
        errEl.textContent = 'The two passwords do not match.';
        errEl.classList.add('is-shown');
        return;
      }
      if (curPwd && pwd === curPwd) {
        errEl.textContent = forced
          ? 'Choose a new password different from your temporary password.'
          : 'Choose a new password different from your current password.';
        errEl.classList.add('is-shown');
        return;
      }

      submitBtn.disabled = true;
      const orig = submitBtn.textContent;
      submitBtn.textContent = 'Saving password...';
      try {
        const res = await changePassword(pwd, curPwd);
        if (res.ok) {
          closeModal();
          showToast('Password updated successfully.', 'success', 2000);
          if (typeof onSuccess === 'function') onSuccess(res.user || getCurrentUser());
        } else {
          errEl.textContent = res.error || 'Could not update password. Please try again.';
          errEl.classList.add('is-shown');
        }
      } catch (err) {
        errEl.textContent = (err && err.message) ? err.message : 'Could not update password. Please try again.';
        errEl.classList.add('is-shown');
      } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = orig;
      }
    });

    setTimeout(() => (currentInput || newInput).focus(), 50);
  }

  function showForcePasswordChangeModal(opts = {}) {
    return showPasswordChangeModal({ ...opts, forced: true });
  }

  const HOME_PAGES = {
    student: 'student_dashboard.html', teacher: 'teacher_dashboard.html', hod: 'admin_dashboard.html',
    gender: 'admin_dashboard.html', dc: 'committee_dashboard.html', vpaa: 'committee_dashboard.html?view=executive',
    president: 'committee_dashboard.html?view=executive', sysadmin: 'sysadmin_dashboard.html',
  };

  function homePageFor(role) {
    return HOME_PAGES[normalizeRole(role)] || 'index.html';
  }

  function logout() {
    setSession(null);
    setCurrentUser(null);
    showToast('You have been logged out.', 'info');
    setTimeout(() => {
      window.location.href = 'login.html';
    }, 400);
  }

  function showToast(message, type = 'info', duration = 3500) {
    let container = document.getElementById('toastContainer');
    if (!container) {
      container = document.createElement('div');
      container.id = 'toastContainer';
      container.style.cssText = 'position:fixed;bottom:24px;right:24px;z-index:9999;display:flex;flex-direction:column;gap:10px;pointer-events:none;';
      document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.style.cssText = `
      padding: 12px 20px;
      border-radius: 8px;
      font-size: 0.92rem;
      font-weight: 600;
      color: #ffffff;
      box-shadow: 0 10px 25px rgba(0,0,0,0.15);
      pointer-events: auto;
      transition: all 0.25s ease;
      opacity: 0;
      transform: translateY(10px);
      display: flex;
      align-items: center;
      gap: 10px;
    `;

    if (type === 'success') toast.style.backgroundColor = '#059669';
    else if (type === 'danger' || type === 'error') toast.style.backgroundColor = '#dc2626';
    else if (type === 'warning') toast.style.backgroundColor = '#d97706';
    else toast.style.backgroundColor = '#2563eb';

    toast.innerHTML = message;
    container.appendChild(toast);

    requestAnimationFrame(() => {
      toast.style.opacity = '1';
      toast.style.transform = 'translateY(0)';
    });

    setTimeout(() => {
      toast.style.opacity = '0';
      toast.style.transform = 'translateY(-10px)';
      setTimeout(() => toast.remove(), 250);
    }, duration);
  }

  function initTheme() {
    const saved = localStorage.getItem(STORAGE_KEYS.THEME) || 'light';
    document.documentElement.dataset.theme = saved;
    updateThemeButtons(saved);
  }

  function toggleTheme() {
    const current = document.documentElement.dataset.theme || 'light';
    const next = current === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    localStorage.setItem(STORAGE_KEYS.THEME, next);
    updateThemeButtons(next);
  }

  function renderThemeSwitchSvg(theme) {
    if (theme === 'dark') {
      return `
        <svg class="theme-switch-svg dark" width="46" height="24" viewBox="0 0 46 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
          <!-- Capsule Track (Dark Mode) -->
          <rect x="0.5" y="0.5" width="45" height="23" rx="11.5" fill="#1e293b" stroke="#334155" stroke-width="1"/>
          <!-- Subtle Sun Silhouette on Left -->
          <circle cx="12" cy="12" r="3" fill="#64748b" opacity="0.4"/>
          <path d="M12 6.5v1M12 16.5v1M6.5 12h1M16.5 12h1M8.1 8.1l.7.7M15.2 15.2l.7.7M8.1 15.9l.7-.7M15.2 8.8l.7-.7" stroke="#64748b" stroke-width="1" stroke-linecap="round" opacity="0.4"/>
          <!-- Sliding Thumb on Right (Moon) -->
          <g filter="drop-shadow(0 2px 4px rgba(0,0,0,0.5))">
            <circle cx="34" cy="12" r="9.5" fill="#0f172a" stroke="#475569" stroke-width="0.75" />
            <path d="M33 7.8a4.5 4.5 0 0 0 4.2 4.2 4.8 4.8 0 1 1-4.2-4.2z" fill="#60a5fa" />
            <circle cx="37" cy="8.5" r="0.8" fill="#93c5fd" />
            <circle cx="31" cy="15.5" r="0.6" fill="#93c5fd" opacity="0.8" />
          </g>
        </svg>
      `;
    } else {
      return `
        <svg class="theme-switch-svg light" width="46" height="24" viewBox="0 0 46 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
          <!-- Capsule Track (Light Mode) -->
          <rect x="0.5" y="0.5" width="45" height="23" rx="11.5" fill="#e2e8f0" stroke="#cbd5e1" stroke-width="1"/>
          <!-- Subtle Moon Silhouette on Right -->
          <path d="M34.5 7.5a4.5 4.5 0 0 0 4.2 4.2 5 5 0 1 1-4.2-4.2z" fill="#94a3b8" opacity="0.45"/>
          <circle cx="38" cy="8.5" r="0.8" fill="#94a3b8" opacity="0.45"/>
          <!-- Sliding Thumb on Left (Sun) -->
          <g filter="drop-shadow(0 2px 4px rgba(0,0,0,0.18))">
            <circle cx="12" cy="12" r="9.5" fill="#ffffff" />
            <circle cx="12" cy="12" r="4.2" fill="#f59e0b" />
            <path d="M12 4.8v1.4M12 17.8v1.4M4.8 12h1.4M17.8 12h1.4M6.9 6.9l1 1M16.1 16.1l1 1M6.9 17.1l1-1M16.1 7.9l1-1" stroke="#f59e0b" stroke-width="1.3" stroke-linecap="round"/>
          </g>
        </svg>
      `;
    }
  }

  function updateThemeButtons(theme) {
    document.querySelectorAll('.theme-toggle-btn').forEach(btn => {
      btn.innerHTML = renderThemeSwitchSvg(theme);
      btn.setAttribute('title', theme === 'dark' ? 'Switch to Light Mode' : 'Switch to Dark Mode');
      btn.setAttribute('aria-label', theme === 'dark' ? 'Switch to Light Mode' : 'Switch to Dark Mode');
    });
  }

  function setupTelegramPopover(user) {
    if (!user) {
      const existing = document.getElementById('telegramPopover');
      if (existing) existing.remove();
      document.body.classList.remove('popover-open');
      return;
    }
    const active = user;
    const initial = (active.name || 'U').charAt(0).toUpperCase();

    let popover = document.getElementById('telegramPopover');
    if (!popover) {
      popover = document.createElement('aside');
      popover.id = 'telegramPopover';
      popover.className = 'telegram-popover';
      popover.setAttribute('role', 'dialog');
      popover.setAttribute('aria-label', 'Profile Information');
      document.body.appendChild(popover);
    }

    const roleCardMeta = {
      teacher: { roleName: 'Course Instructor / Faculty', idLabel: 'Faculty ID', fallbackId: 'FAC/4891/08', deptLabel: 'Department', fallbackDept: 'Information Technology' },
      hod: { roleName: 'Department Head (HoD)', idLabel: 'Administrator ID', fallbackId: 'HOD/1022/02', deptLabel: 'Academic Department', fallbackDept: 'Department of Information Technology' },
      gender: { roleName: 'Gender Directorate (read-only)', idLabel: 'Directorate ID', fallbackId: 'DIR/5512/03', deptLabel: 'Access', fixedDept: 'Reads gender-related disciplinary cases; Disciplinary Committee decides them' },
      dc: { roleName: 'Disciplinary Committee Chair', idLabel: 'Committee ID', fallbackId: 'UDC/7710/05', deptLabel: 'Statutory Authority', fixedDept: 'Disciplinary Committee' },
      vpaa: { roleName: 'Vice President for Academic Affairs', idLabel: 'Executive ID', fallbackId: 'VPAA/0002/03', deptLabel: 'Academic Affairs', fixedDept: 'Office of the Vice President for Academic Affairs' },
      president: { roleName: 'University President & Executive', idLabel: 'Executive ID', fallbackId: 'EXEC/0001/01', deptLabel: 'Executive Authority', fixedDept: 'Office of the President & Vice President for Academic Affairs' },
      sysadmin: { roleName: 'System Administrator (ICT)', idLabel: 'Staff ID', fallbackId: 'ICT/0007/10', deptLabel: 'Office', fallbackDept: 'ICT Directorate' },
    };
    const meta = roleCardMeta[active.role];
    const roleName = meta ? meta.roleName : 'Undergraduate Student';
    const idLabel = meta ? meta.idLabel : 'Student ID';
    const idVal = active.institutional_id || (meta ? (active.staffId || meta.fallbackId) : (active.studentId || 'ugr/12345/16'));
    const deptLabel = meta ? meta.deptLabel : 'Department';
    const deptName = meta ? (meta.fixedDept || active.department || meta.fallbackDept) : (active.department || 'Information Technology');
    const signedIn = isSignedIn();
    const initialEmail = active.email || '';

    const popIcon = (body, size = 13) =>
      `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${body}</svg>`;
    const POPOVER_ICONS = {
      user: popIcon('<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>', 12),
      id: popIcon('<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M15 8h2"/><path d="M15 12h2"/><path d="M7 16h10"/>', 12),
      role: popIcon('<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>', 12),
      dept: popIcon('<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>', 12),
      bell: popIcon('<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>', 14),
      mail: popIcon('<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>', 14),
      telegram: `<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13"/><path d="m22 2-7 20-4-9-9-4 20-7z"/></svg>`,
      lock: popIcon('<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>', 14),
    };

    popover.innerHTML = `
      <div class="telegram-card-header">
        <div class="telegram-user-info">
          <div class="telegram-avatar-badge">${escapeHtml(initial)}</div>
          <div class="telegram-meta">
            <h3>${escapeHtml(active.name || '')}</h3>
            <p>${escapeHtml(idVal)}</p>
          </div>
        </div>
        <button type="button" id="teleCloseBtn" class="telegram-close-btn" aria-label="Close profile popover">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
          </svg>
        </button>
      </div>
      <div class="telegram-card-body">
        <div class="telegram-details-list">
          <div class="telegram-detail-row">
            <span class="telegram-label">${POPOVER_ICONS.user}<span>Full Name</span></span>
            <span class="telegram-value">${escapeHtml(active.name || '')}</span>
          </div>
          <div class="telegram-detail-row">
            <span class="telegram-label">${POPOVER_ICONS.id}<span>${escapeHtml(idLabel)}</span></span>
            <span class="telegram-value" style="font-variant-numeric: tabular-nums;">${escapeHtml(idVal)}</span>
          </div>
          <div class="telegram-detail-row">
            <span class="telegram-label">${POPOVER_ICONS.role}<span>Institutional Role</span></span>
            <span class="telegram-value">${escapeHtml(roleName)}</span>
          </div>
          <div class="telegram-detail-row">
            <span class="telegram-label">${POPOVER_ICONS.dept}<span>${escapeHtml(deptLabel)}</span></span>
            <span class="telegram-value">${escapeHtml(deptName)}</span>
          </div>
        </div>
        <div class="popover-notif-box">
          <div class="popover-section-title">${POPOVER_ICONS.bell}<span>Notifications &amp; Email</span></div>
          <form id="popoverEmailForm" class="popover-email-form" novalidate>
            <label class="telegram-label" for="popoverEmailInput">Recovery &amp; alert email</label>
            <div class="popover-email-row">
              <div class="popover-input-wrap">
                <span class="popover-input-icon" aria-hidden="true">${POPOVER_ICONS.mail}</span>
                <input type="email" id="popoverEmailInput" value="${escapeHtml(initialEmail)}" placeholder="name@ambou.edu.et" autocomplete="email" spellcheck="false">
              </div>
              <button type="submit" id="popoverSaveEmailBtn" class="btn btn-secondary btn-sm">Save</button>
            </div>
            <label class="popover-email-check">
              <input type="checkbox" id="popoverNotifyEmail" checked>
              <span>Receive case updates by email</span>
            </label>
          </form>
          <button type="button" id="popoverConnectTgBtn" class="btn btn-primary btn-sm popover-action-btn">
            ${POPOVER_ICONS.telegram}<span class="popover-btn-label">Connect Telegram</span>
          </button>
        </div>
        ${signedIn ? `
        <div class="popover-security-box">
          <button type="button" id="popoverChangePwdBtn" class="btn btn-secondary btn-sm popover-action-btn">
            ${POPOVER_ICONS.lock}<span>Change Password</span>
          </button>
        </div>
        ` : ''}
      </div>
    `;

    let prefsLoaded = false;
    async function loadPopoverPrefs() {
      if (!signedIn || prefsLoaded) return;
      prefsLoaded = true;
      const res = await fetchNotificationPrefs();
      if (!res.ok || !res.preferences) return;
      const prefs = res.preferences;
      const emailEl = document.getElementById('popoverEmailInput');
      const notifyEl = document.getElementById('popoverNotifyEmail');
      const tgBtn = document.getElementById('popoverConnectTgBtn');
      const tgLabel = tgBtn ? tgBtn.querySelector('.popover-btn-label') : null;
      if (emailEl && prefs.email !== undefined) emailEl.value = prefs.email || '';
      if (notifyEl && prefs.notify_email !== undefined) notifyEl.checked = isFlagActive(prefs.notify_email);
      if (tgBtn && (prefs.telegram_linked === true || prefs.telegram_linked === 't' || prefs.telegram_linked === 'true' || prefs.telegram_linked === 1)) {
        const linkedText = prefs.telegram_username ? `Telegram linked (@${prefs.telegram_username})` : 'Telegram linked (Reconnect)';
        if (tgLabel) tgLabel.textContent = linkedText;
        else tgBtn.textContent = linkedText;
      }
    }

    const emailForm = document.getElementById('popoverEmailForm');
    if (emailForm) {
      emailForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        e.stopPropagation();
        const emailInput = document.getElementById('popoverEmailInput');
        const notifyCheck = document.getElementById('popoverNotifyEmail');
        const saveBtn = document.getElementById('popoverSaveEmailBtn');
        let email = '';
        try {
          email = validateOptionalEmail(emailInput ? emailInput.value : '') || '';
        } catch (err) {
          showToast(err.message, 'danger');
          if (emailInput) emailInput.focus();
          return;
        }
        if (!signedIn) {
          showToast('Please sign in again to save your settings.', 'danger');
          return;
        }
        const orig = saveBtn.textContent;
        saveBtn.disabled = true;
        saveBtn.textContent = '...';
        try {
          const res = await saveNotificationPrefs({
            email,
            notify_email: notifyCheck ? !!notifyCheck.checked : true,
          });
          if (res.ok) {
            const cur = getCurrentUser();
            if (cur) setCurrentUser({ ...cur, email });
            showToast('Email and notification settings saved.', 'success');
          } else {
            showToast(res.error || 'Could not save email settings.', 'danger');
          }
        } finally {
          saveBtn.disabled = false;
          saveBtn.textContent = orig;
        }
      });
    }

    const changePwdBtn = document.getElementById('popoverChangePwdBtn');
    if (changePwdBtn) {
      changePwdBtn.onclick = (e) => {
        e.stopPropagation();
        closePopover();
        showPasswordChangeModal({ forced: false });
      };
    }

    const closeBtn = document.getElementById('teleCloseBtn');
    if (closeBtn) {
      closeBtn.onclick = (e) => {
        e.stopPropagation();
        closePopover();
      };
    }

    const connectTgBtn = document.getElementById('popoverConnectTgBtn');
    if (connectTgBtn) {
      connectTgBtn.onclick = async (e) => {
        e.stopPropagation();
        if (connectTgBtn.disabled) return;
        const label = connectTgBtn.querySelector('.popover-btn-label');
        const origLabel = label ? label.textContent : '';
        connectTgBtn.disabled = true;
        if (label) label.textContent = 'Opening Telegram...';
        // Open tab synchronously inside the click gesture so browsers don't block it after await.
        const tgWin = window.open('about:blank', '_blank');
        if (tgWin) tgWin.opener = null;
        try {
          const res = await requestTelegramLink();
          if (res.ok && res.deep_link) {
            if (tgWin && !tgWin.closed) {
              tgWin.location.href = res.deep_link;
            } else {
              window.location.href = res.deep_link;
            }
            showToast('Opening Telegram Bot deep-link...', 'success');
          } else {
            if (tgWin && !tgWin.closed) tgWin.close();
            showToast(res.error || 'Configure TELEGRAM_BOT_TOKEN & Supabase env vars on Vercel to activate 1-click Telegram linking.', 'info', 4500);
          }
        } catch (err) {
          if (tgWin && !tgWin.closed) tgWin.close();
          showToast('Could not start Telegram linking. Please try again.', 'danger');
        } finally {
          connectTgBtn.disabled = false;
          if (label && origLabel) label.textContent = origLabel;
        }
      };
    }

    function togglePopover() {
      const isOpen = popover.classList.contains('open');
      if (isOpen) closePopover();
      else openPopover();
    }

    function openPopover() {
      popover.classList.add('open');
      document.body.classList.add('popover-open');
      const trig = document.getElementById('navProfileTrigger');
      if (trig) trig.classList.add('active');
      loadPopoverPrefs();
    }

    function closePopover() {
      popover.classList.remove('open');
      document.body.classList.remove('popover-open');
      const trig = document.getElementById('navProfileTrigger');
      if (trig) trig.classList.remove('active');
    }

    const trigger = document.getElementById('navProfileTrigger');
    if (trigger) {
      trigger.onclick = (e) => {
        e.stopPropagation();
        togglePopover();
      };
    }

    document.addEventListener('click', (e) => {
      if (popover && popover.classList.contains('open')) {
        const trig = document.getElementById('navProfileTrigger');
        if (!popover.contains(e.target) && (!trig || !trig.contains(e.target))) {
          closePopover();
        }
      }
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') closePopover();
    });
  }

  function renderNavigation() {
    const user = getCurrentUser();
    const navEl = document.querySelector('nav.main-nav');
    if (navEl && !navEl.querySelector('.nav-container')) {
      navEl.innerHTML = `
        <div class="nav-container">
          <a href="index.html" class="nav-brand">
            <img src="assets/images/logo.png" alt="Ambo University" width="40" height="40">
            <div class="brand-info">
              <span class="brand-title">Ambo University</span>
              <span class="brand-subtitle">Complaint Management System</span>
            </div>
          </a>
          <ul class="nav-menu" id="navLinks"></ul>
          <div class="nav-actions">
            <button class="theme-toggle-btn" aria-label="Toggle theme"></button>
            <div id="navUserBadge"></div>
            <button class="mobile-nav-toggle" id="mobileNavToggle" aria-label="Open menu">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="3" y1="12" x2="21" y2="12"></line>
                <line x1="3" y1="6" x2="21" y2="6"></line>
                <line x1="3" y1="18" x2="21" y2="18"></line>
              </svg>
            </button>
          </div>
        </div>
      `;
      updateThemeButtons(document.documentElement.dataset.theme || 'light');
    }

    const footerEl = document.querySelector('footer.site-footer');
    if (footerEl && !footerEl.firstElementChild) {
      const variant = footerEl.dataset.footer || '';
      footerEl.innerHTML = variant === 'full'
        ? `<div class="container"><p><strong>Ambo University Complaint Management System</strong></p><p>Better future through Knowledge and Wisdom!</p><p class="footer-contact">P.O. Box 19, Ambo, Oromia, Ethiopia &bull; Phone: +251 11 236 2017 &bull; info@ambou.edu.et</p><p style="margin-top: 10px; font-size: 0.78rem;">&copy; 2026 Ambo University. All rights reserved.</p></div>`
        : variant === 'campus'
          ? `<div class="container"><p><strong>Ambo University Complaint Management System</strong></p><p>Main Campus &bull; P.O. Box 19, Ambo, Oromia, Ethiopia</p><p style="margin-top: 8px; font-size: 0.78rem;">&copy; 2026 Ambo University. All rights reserved.</p></div>`
          : `<div class="container"><p>&copy; 2026 Ambo University Complaint Management System. All rights reserved.</p></div>`;
    }

    const navLinksContainer = document.getElementById('navLinks');
    const userBadgeContainer = document.getElementById('navUserBadge');
    const currentPage = window.location.pathname.split('/').pop() || 'index.html';

    document.querySelectorAll('.theme-toggle-btn').forEach(btn => {
      btn.addEventListener('click', toggleTheme);
    });

    const mobileToggle = document.getElementById('mobileNavToggle');
    if (mobileToggle && navLinksContainer) {
      mobileToggle.addEventListener('click', () => {
        navLinksContainer.classList.toggle('open');
      });
    }

    if (!navLinksContainer) return;

    const navUser = (user && !user.must_change_password && currentPage !== 'login.html') ? user : null;
    const isExecView = window.location.search.includes('view=executive');
    const roleNavLinks = {
      guest: [['index.html', 'Home'], ['submission_guide.html', 'Workflow Guide']],
      student: [['index.html', 'Home'], ['student_dashboard.html', 'Dashboard'], ['my_complaints.html', 'Complaints'], ['student_conduct.html', 'Conduct']],
      teacher: [['index.html', 'Home'], ['teacher_dashboard.html', 'Faculty Dashboard']],
      hod: [['index.html', 'Home'], ['admin_dashboard.html', 'Department Head (HoD)'], ['admin_all_complaints.html', 'All Complaints'], ['roster.html', 'Course List']],
      gender: [['index.html', 'Home'], ['admin_dashboard.html', 'Gender-Related Cases']],
      dc: [['index.html', 'Home'], ['committee_dashboard.html', 'Conduct Cases', currentPage === 'committee_dashboard.html' && !isExecView], ['student_conduct.html', 'Student Conduct']],
      // The system administrator has no complaint pages at all.
      sysadmin: [['sysadmin_dashboard.html', 'Accounts &amp; Roles']],
      vpaa: [['index.html', 'Home'], ['committee_dashboard.html?view=executive', 'My Cases', currentPage === 'committee_dashboard.html'], ['admin_all_complaints.html', 'Academic Cases']],
      president: [['index.html', 'Home'], ['committee_dashboard.html?view=executive', 'My Cases', currentPage === 'committee_dashboard.html' && isExecView], ['admin_all_complaints.html', 'All Complaints'], ['student_conduct.html', 'Student Conduct']],
    };
    const items = [...(roleNavLinks[navUser ? navUser.role : 'guest'] || roleNavLinks.guest)];
    // The public tracker is for students and visitors following a complaint with its code.
    // Staff open case files from their dashboards, so they don't get the link.
    if (!navUser || navUser.role === 'student') items.push(['track_complaint.html', navUser ? 'Track' : 'Track Case']);
    navLinksContainer.innerHTML = items.map(([href, label, active]) => {
      const isActive = active !== undefined ? active : currentPage === href;
      return `<li><a class="nav-link ${isActive ? 'active' : ''}" href="${href}">${label}</a></li>`;
    }).join('');

    if (userBadgeContainer) {
      if (user && currentPage !== 'login.html') {
        const initial = escapeHtml((user.name || 'U').charAt(0).toUpperCase());
        userBadgeContainer.innerHTML = `
          <button type="button" id="navProfileTrigger" class="nav-profile-pill" aria-label="Open Profile Details" title="Click to view credentials">
            <span class="nav-profile-avatar">${initial}</span>
            <span class="nav-profile-name">${escapeHtml(user.name || '')}</span>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </button>
          <button class="nav-logout-btn" id="logoutBtn" title="Sign out">Sign Out</button>
        `;
        const logoutBtn = document.getElementById('logoutBtn');
        if (logoutBtn) logoutBtn.addEventListener('click', logout);
        setupTelegramPopover(user);
      } else {
        userBadgeContainer.innerHTML = currentPage === 'login.html'
          ? ''
          : `<a class="nav-login-btn" href="login.html">Sign In</a>`;
        setupTelegramPopover(null);
      }
    }
  }

  function debounce(fn, delay = 250) {
    let timer = null;
    return function (...args) {
      clearTimeout(timer);
      timer = setTimeout(() => fn.apply(this, args), delay);
    };
  }

  const DRAFT_STORAGE_KEY = 'ambo_cms_draft_complaint';

  function initDraftAutoSave() {
    const form = document.getElementById('complaintForm');
    if (!form) return;

    const isEditing = new URLSearchParams(window.location.search).has('edit');
    const monitoredFields = ['department', 'courseName', 'teacherName', 'incidentDate', 'complaintTitle', 'urgency', 'complaintMessage'];

    if (!isEditing) {
      try {
        const rawDraft = sessionStorage.getItem(DRAFT_STORAGE_KEY);
        if (rawDraft) {
          const draft = JSON.parse(rawDraft);
          let restoredCount = 0;
          monitoredFields.forEach(field => {
            const el = document.getElementById(field);
            if (el && draft[field] !== undefined && draft[field] !== '') {
              el.value = draft[field];
              restoredCount++;
            }
          });
          if (draft.track) {
            const trackRadio = form.querySelector(`input[name="complaintTrack"][value="${draft.track}"]`);
            if (trackRadio) {
              trackRadio.checked = true;
              restoredCount++;
            }
          }
          if (typeof draft.isIdentitySealed === 'boolean') {
            const anonEl = document.getElementById('anonymousToggle');
            if (anonEl) anonEl.checked = draft.isIdentitySealed;
          }
          if (draft.category) {
            const radio = form.querySelector(`input[name="category"][value="${draft.category}"]`);
            if (radio) {
              radio.checked = true;
              restoredCount++;
            }
          }
          if (restoredCount > 0) {
            showToast('Draft restored from your current session.', 'info', 2500);
          }
        }
      } catch (e) {
        console.warn('[Ambo CMS] Draft restoration error:', e);
      }
    }

    const saveDraftDebounced = debounce(() => {
      if (isEditing) return;
      const draft = {};
      monitoredFields.forEach(field => {
        const el = document.getElementById(field);
        if (el) draft[field] = el.value;
      });
      const selectedTrack = form.querySelector('input[name="complaintTrack"]:checked');
      if (selectedTrack) draft.track = selectedTrack.value;
      const anonEl = document.getElementById('anonymousToggle');
      if (anonEl) draft.isIdentitySealed = !!anonEl.checked;
      const selectedRadio = form.querySelector('input[name="category"]:checked');
      if (selectedRadio) draft.category = selectedRadio.value;
      sessionStorage.setItem(DRAFT_STORAGE_KEY, JSON.stringify(draft));
    }, 350);

    form.addEventListener('input', saveDraftDebounced);
    form.addEventListener('change', saveDraftDebounced);

    form.addEventListener('submit', () => {
      sessionStorage.removeItem(DRAFT_STORAGE_KEY);
    });
  }

  function initStudentIdValidator() {
    const studentIdInput = document.getElementById('studentId');
    if (!studentIdInput) return;

    const pattern = /^(ugr|pgr)\/\d{4,6}\/\d{2}$/i;
    studentIdInput.addEventListener('input', () => {
      const val = studentIdInput.value.trim();
      if (!val) {
        studentIdInput.style.borderColor = '';
        return;
      }
      if (pattern.test(val)) {
        studentIdInput.style.borderColor = 'var(--success)';
      } else {
        studentIdInput.style.borderColor = 'var(--warning)';
      }
    });
  }

  let deferredInstallPrompt = null;

  function initPWA() {
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', () => {
        navigator.serviceWorker.register('./sw.js')
          .then((reg) => {
            reg.update();
            console.log('[Ambo CMS PWA] Service Worker registered and updated with scope:', reg.scope);
          })
          .catch((err) => {
            console.log('[Ambo CMS PWA] Service Worker registration failed:', err);
          });
      });
    }

    window.addEventListener('beforeinstallprompt', (e) => {
      e.preventDefault();
      deferredInstallPrompt = e;
      showPwaInstallPopup();
    });

    window.addEventListener('online', () => {
      showToast('Internet connection restored.', 'success');
    });

    window.addEventListener('offline', () => {
      showToast('You are offline. CMS is running from local cache.', 'warning');
    });
  }

  function showPwaInstallPopup() {
    if (sessionStorage.getItem('ambo_pwa_prompt_dismissed') === 'true') return;
    if (document.getElementById('pwaInstallPopup')) return;

    const popup = document.createElement('div');
    popup.id = 'pwaInstallPopup';
    popup.className = 'pwa-install-popup';
    popup.setAttribute('role', 'dialog');
    popup.setAttribute('aria-labelledby', 'pwaInstallTitle');
    popup.setAttribute('aria-describedby', 'pwaInstallDesc');

    popup.innerHTML = `
      <div class="pwa-popup-header">
        <img src="assets/images/logo.png" alt="Ambo University Logo" class="pwa-popup-logo">
        <div class="pwa-popup-titles">
          <h4 id="pwaInstallTitle">Install Ambo CMS App</h4>
          <p id="pwaInstallDesc">Fast offline access & instant complaint tracking on your device.</p>
        </div>
        <button type="button" class="pwa-popup-close" id="pwaDismissIconBtn" aria-label="Dismiss installation prompt">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
          </svg>
        </button>
      </div>
      <div class="pwa-popup-actions">
        <button type="button" class="btn btn-secondary btn-sm" id="pwaNotNowBtn">Not Now</button>
        <button type="button" class="btn btn-primary btn-sm pwa-install-action" id="pwaInstallActionBtn">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
            <polyline points="7 10 12 15 17 10"></polyline>
            <line x1="12" y1="15" x2="12" y2="3"></line>
          </svg>
          <span>Install App</span>
        </button>
      </div>
    `;

    document.body.appendChild(popup);

    requestAnimationFrame(() => {
      popup.classList.add('show');
    });

    function dismissPopup() {
      popup.classList.remove('show');
      sessionStorage.setItem('ambo_pwa_prompt_dismissed', 'true');
      setTimeout(() => popup.remove(), 260);
    }

    const dismissIconBtn = document.getElementById('pwaDismissIconBtn');
    const notNowBtn = document.getElementById('pwaNotNowBtn');
    const installBtn = document.getElementById('pwaInstallActionBtn');

    if (dismissIconBtn) dismissIconBtn.addEventListener('click', dismissPopup);
    if (notNowBtn) notNowBtn.addEventListener('click', dismissPopup);

    if (installBtn) {
      installBtn.addEventListener('click', async () => {
        if (!deferredInstallPrompt) {
          dismissPopup();
          return;
        }
        deferredInstallPrompt.prompt();
        const choice = await deferredInstallPrompt.userChoice;
        if (choice.outcome === 'accepted') {
          showToast('Ambo CMS App installed successfully!', 'success');
        }
        deferredInstallPrompt = null;
        dismissPopup();
      });
    }
  }

  function buildTrackingStages(track, status) {
    const isMisc = track === 'disciplinary';
    const stages = isMisc
      ? [
          { key: 'intake', label: 'Received by Disciplinary Committee' },
          { key: 'hearing', label: 'Disciplinary Committee Hearing' },
          { key: 'recommendation', label: 'Disciplinary Committee Recommendation' },
          { key: 'council', label: 'Council Decision' },
          { key: 'decree', label: 'Presidential Decree' }
        ]
      : [
          { key: 'submitted', label: 'Submitted' },
          { key: 'triage', label: 'HoD Triage & Assignment' },
          { key: 'review', label: 'Teacher Review' },
          { key: 'endorsed', label: 'Registrar Endorsed / Closed' }
        ];

    let stepIdx = 0;
    if (isMisc) {
      if (['dc_hearing', 'escalated', 'committee_review'].includes(status)) stepIdx = 1;
      else if (status === 'sanction_recommended') stepIdx = 2;
      else if (status === 'council_decided') stepIdx = 3;
      else if (['resolved', 'president_review', 'declined'].includes(status)) stepIdx = 4;
    } else {
      if (status === 'assigned') stepIdx = 1;
      else if (['in_progress', 'needs_confirmation', 'academic_appeal'].includes(status)) stepIdx = 2;
      else if (['resolved', 'declined', 'withdrawn'].includes(status)) stepIdx = 3;
    }

    return stages.map((s, idx) => ({
      ...s,
      state: idx < stepIdx ? 'completed' : idx === stepIdx ? (['resolved', 'declined', 'withdrawn'].includes(status) ? 'completed' : 'current') : 'pending'
    }));
  }

  async function apiRequest(path, options = {}) {
    const headers = { 'Content-Type': 'application/json', ...(options.headers || {}) };
    const token = await freshAccessToken();
    if (token) {
      headers['Authorization'] = `Bearer ${token}`;
    }

    try {
      const resp = await fetch(path, { ...options, headers });
      const data = await resp.json().catch(() => ({}));
      return { ok: resp.ok && data.ok !== false, status: resp.status, ...data };
    } catch (err) {
      return { ok: false, status: 0, error: err && err.message ? err.message : 'Network unavailable' };
    }
  }

  async function uploadAttachment(complaintId, file) {
    if (!complaintId || !file) return { ok: false, error: 'Missing complaint or file.' };
    const fileErr = validateUploadFile(file);
    if (fileErr) return { ok: false, error: fileErr };
    const signed = await apiRequest('api/attachments/sign_upload.php', {
      method: 'POST',
      body: JSON.stringify({
        complaint_id: complaintId,
        filename: file.name,
        mime_type: file.type || 'application/octet-stream',
        size_bytes: file.size
      })
    });
    if (!signed.ok || !signed.signed_upload_url) {
      return { ok: false, error: signed.error || 'Could not obtain upload URL.' };
    }
    try {
      const putResp = await fetch(signed.signed_upload_url, {
        method: 'PUT',
        headers: { 'Content-Type': file.type || 'application/octet-stream' },
        body: file
      });
      if (!putResp.ok) {
        return { ok: false, error: `File upload failed (${putResp.status}).` };
      }
      return { ok: true, storagePath: signed.storage_path, attachmentId: signed.attachment_id || null };
    } catch (err) {
      return { ok: false, error: err && err.message ? err.message : 'File upload failed.' };
    }
  }

  async function submitComplaint(data) {
    const payload = {
      department: data.department,
      course: data.course,
      category: data.category,
      track: data.track,
      is_identity_sealed: !!data.isIdentitySealed,
      is_gender_related: !!data.isGenderRelated,
      severity: data.severity,
      urgency: data.urgency,
      title: data.title,
      message: data.message,
      teacher_name: data.teacherName || null,
      incident_date: data.incidentDate || null,
      attachment_name: data.attachmentName || null,
      student_id: data.studentId || null
    };
    const apiRes = await apiRequest('api/complaints/create.php', {
      method: 'POST',
      body: JSON.stringify(payload)
    });
    if (apiRes.ok && apiRes.complaint && apiRes.complaint.id) {
      const serverRecord = apiRes.complaint;
      let uploadError = null;
      if (data.attachmentFile) {
        const up = await uploadAttachment(serverRecord.id, data.attachmentFile);
        if (!up.ok) uploadError = up.error;
      }
      const mapped = normalizeServerComplaint(serverRecord);
      const synced = upsertLocalComplaint(mapped);
      return { ok: true, source: 'api', complaint: synced, uploadError };
    }
    if (isSignedIn()) {
      throw new Error(apiRes.error || 'Could not submit your complaint. Please try again.');
    }
    const created = addComplaint(data);
    return { ok: true, source: 'local', complaint: created };
  }

  async function downloadAttachment(attachmentId) {
    const id = String(attachmentId || '').trim();
    if (!id) throw new Error('Attachment reference is missing.');
    if (!isSignedIn()) throw new Error('Sign in to download uploaded files.');
    const res = await apiRequest(`api/attachments/sign_download.php?attachment_id=${encodeURIComponent(id)}`, { method: 'GET' });
    if (!res.ok || !res.signed_download_url) {
      throw new Error(res.error || 'Could not generate download link.');
    }
    return res;
  }

  async function trackComplaint(rawId) {
    const id = normalizeReference(rawId);
    const query = `api/complaints/track.php?id=${encodeURIComponent(id)}`;
    const apiRes = await apiRequest(query, { method: 'GET' });
    if (apiRes.ok && apiRes.tracking) {
      return { ok: true, source: 'api', tracking: apiRes.tracking };
    }

    // Demo fallback, same rule as the server: a random reference opens the case on its
    // own; an old one (CMP-101) only for a signed-in person allowed to see it. One
    // message for every miss, so it never confirms which references exist.
    const notRecognised = 'That reference does not match a complaint. Check it and try again.';
    const local = getComplaintById(id);
    const viewer = getCurrentUser();
    const opensWithoutLogin = !!local && RANDOM_REFERENCE.test(local.id);
    if (!local || (!opensWithoutLogin && !(viewer && canView(viewer, local)))) {
      return { ok: false, error: apiRes.error || notRecognised };
    }

    const track = local.track || (local.severity === 'serious' ? 'disciplinary' : 'academic');
    return {
      ok: true,
      source: 'local',
      tracking: {
        id: local.id,
        title: local.title,
        department: local.department,
        course: local.course,
        category: local.category,
        track,
        status: local.status,
        is_identity_sealed: !!(local.isIdentitySealed || local.isAnonymous),
        submitted_date: local.submittedDate,
        sla_due_at: local.slaDueAt || null,
        appeal_deadline_at: local.appealDeadlineAt || null,
        audit_chain_valid: true,
        stages: buildTrackingStages(track, local.status),
        timeline: local.timeline || []
      }
    };
  }

  async function requestTelegramLink() {
    return apiRequest('api/telegram/link.php', { method: 'POST', body: '{}' });
  }

  async function fetchNotificationPrefs() {
    return apiRequest('api/notifications/preferences.php', { method: 'GET' });
  }

  async function saveNotificationPrefs(prefs) {
    return apiRequest('api/notifications/preferences.php', {
      method: 'POST',
      body: JSON.stringify(prefs)
    });
  }

  function isoDaysFromNow(days) {
    return new Date(Date.now() + days * 86400000).toISOString().replace(/\.\d{3}Z$/, 'Z');
  }

  function defaultDemoWarnings() {
    return [
      {
        id: 'w-demo-1',
        student_uuid: 'demo-student-abebe',
        student_id: 'ugr/12345/16',
        complaint_id: 'AMB-4A12-0091',
        facts: 'The signed laboratory register and grading sheet confirm the student did not attend the practical assessment claimed as omitted.',
        proof_attachment_id: null,
        status: 'confirmed',
        issued_at: isoDaysFromNow(-45),
        confirmed_at: isoDaysFromNow(-38),
        expires_at: isoDaysFromNow(327),
        is_active: true,
      },
      {
        id: 'w-demo-2',
        student_uuid: 'demo-student-abebe',
        student_id: 'ugr/12345/16',
        complaint_id: 'AMB-4A12-0094',
        facts: 'The original exam booklet shows Question 3 was left blank; the student asserted a marking deduction on an unattempted item.',
        proof_attachment_id: null,
        status: 'confirmed',
        issued_at: isoDaysFromNow(-12),
        confirmed_at: isoDaysFromNow(-5),
        expires_at: isoDaysFromNow(360),
        is_active: true,
      },
    ];
  }

  function defaultDemoConductCases(warnings) {
    const abebeWarnings = warnings.filter(w => w.student_id === 'ugr/12345/16');
    return [
      {
        id: 'CC-DEMO-01',
        student_uuid: 'demo-student-abebe',
        student_name: 'Abebe Kebede',
        student_id: 'ugr/12345/16',
        department: 'Information Technology',
        warning_ids: abebeWarnings.map(w => w.id),
        warnings: abebeWarnings,
        status: 'open',
        opened_at: isoDaysFromNow(-4),
        penalty: null,
        legal_basis: null,
        decided_by: null,
        decided_by_name: null,
        decided_at: null,
        appeal_deadline_at: null,
        appeal_grounds: null,
        appeal_decision: null,
        appeal_decided_by: null,
        appeal_decided_by_name: null,
        appeal_decided_at: null,
        can_president_decide: true,
      },
      {
        id: 'CC-DEMO-02',
        student_uuid: 'demo-student-lensa',
        student_name: 'Lensa Bekele',
        student_id: 'ugr/20511/16',
        department: 'Information Technology',
        warning_ids: ['w-demo-3', 'w-demo-4'],
        warnings: [
          {
            id: 'w-demo-3',
            complaint_id: 'AMB-5B19-0102',
            facts: 'Course attendance log verified by two lab assistants showed zero attendance in the cited lab week.',
            status: 'confirmed',
            issued_at: isoDaysFromNow(-60),
            confirmed_at: isoDaysFromNow(-53),
            expires_at: isoDaysFromNow(312),
            is_active: true,
          },
          {
            id: 'w-demo-4',
            complaint_id: 'AMB-5B19-0118',
            facts: 'Original answer script matched the posted rubric marks without omitted pages.',
            status: 'confirmed',
            issued_at: isoDaysFromNow(-16),
            confirmed_at: isoDaysFromNow(-9),
            expires_at: isoDaysFromNow(356),
            is_active: true,
          },
        ],
        status: 'appealed',
        opened_at: isoDaysFromNow(-8),
        penalty: 'Formal Written Reprimand on Student Academic File',
        legal_basis: 'Ambo University Senate Legislation, Student Code of Conduct Art. 142 & Proclamation No. 1152/2019',
        decided_by: '5',
        decided_by_name: 'Dr. Daniel',
        decided_at: isoDaysFromNow(-4),
        appeal_deadline_at: isoDaysFromNow(3),
        appeal_grounds: 'My second complaint was based on a week-2 draft rubric posted before the updated key was announced; I did not intend to file a false accusation.',
        appeal_decision: null,
        appeal_decided_by: null,
        appeal_decided_by_name: null,
        appeal_decided_at: null,
        can_president_decide: true,
      },
    ];
  }

  function getDemoWarnings() {
    if (localStorage.getItem(STORAGE_KEYS.DATA_VERSION) !== DATA_VERSION) {
      localStorage.removeItem(STORAGE_KEYS.CONDUCT_CASES);
      localStorage.removeItem(STORAGE_KEYS.WARNINGS);
      localStorage.setItem(STORAGE_KEYS.DATA_VERSION, DATA_VERSION);
    }
    const raw = localStorage.getItem(STORAGE_KEYS.WARNINGS);
    if (!raw) {
      const seed = defaultDemoWarnings();
      writeStore(STORAGE_KEYS.WARNINGS, seed);
      return seed;
    }
    try { return JSON.parse(raw); } catch (_) { return defaultDemoWarnings(); }
  }

  function getDemoConductCases() {
    const warnings = getDemoWarnings();
    const raw = localStorage.getItem(STORAGE_KEYS.CONDUCT_CASES);
    if (!raw) {
      const seed = defaultDemoConductCases(warnings);
      writeStore(STORAGE_KEYS.CONDUCT_CASES, seed);
      return seed;
    }
    try { return JSON.parse(raw); } catch (_) { return defaultDemoConductCases(warnings); }
  }

  async function fetchConductData() {
    const user = getCurrentUser();
    if (!user || !['student', 'dc', 'president'].includes(user.role)) {
      throw new Error('Only students, the Disciplinary Committee, and the President may view student conduct cases.');
    }
    if (isSignedIn()) {
      const res = await apiRequest('api/conduct/index.php', { method: 'GET' });
      if (!res.ok) {
        throw new Error(res.error || 'Could not load student conduct cases.');
      }
      return {
        cases: Array.isArray(res.cases) ? res.cases : [],
        warnings: Array.isArray(res.warnings) ? res.warnings : [],
        active_warning_count: Number(res.active_warning_count || 0),
        warning_threshold: Number(res.warning_threshold || 2),
      };
    }

    const allCases = getDemoConductCases();
    if (user.role === 'student') {
      const sid = String(user.studentId || user.institutional_id || '').toLowerCase();
      const myWarnings = getDemoWarnings().filter(w => String(w.student_id || '').toLowerCase() === sid);
      const activeCount = myWarnings.filter(w => w.is_active).length;
      const myCases = allCases.filter(c => String(c.student_id || '').toLowerCase() === sid);
      return {
        cases: myCases,
        warnings: myWarnings,
        active_warning_count: activeCount,
        warning_threshold: 2,
      };
    }
    return { cases: allCases, warnings: [], active_warning_count: 0, warning_threshold: 2 };
  }

  async function submitConductAction(caseId, action, payload = {}) {
    const user = getCurrentUser();
    if (!user || !['student', 'dc', 'president'].includes(user.role)) {
      throw new Error('Access restricted.');
    }
    if (isSignedIn()) {
      const res = await postJson('api/conduct/action.php', { id: caseId, action, ...payload });
      if (!res.ok) {
        throw new Error(res.error || 'Could not update the conduct case.');
      }
      return res.case;
    }

    const list = getDemoConductCases();
    const idx = list.findIndex(c => c.id === caseId);
    if (idx === -1) throw new Error('Case not found.');
    const item = { ...list[idx] };
    const nowIso = isoDaysFromNow(0);

    if (action === 'record_penalty') {
      if (user.role !== 'dc') throw new Error('Only the Disciplinary Committee decides the penalty.');
      if (item.status !== 'open') throw new Error('A penalty is already recorded for this case.');
      const penalty = String(payload.penalty || '').trim();
      const legalBasis = String(payload.legal_basis || '').trim();
      if (!penalty || penalty.length > 300) throw new Error('Write the penalty decided (up to 300 characters).');
      if (legalBasis.length < 10) throw new Error("Name the rule the penalty rests on: the article of Ambo University's rules or the Ethiopian Higher Education Proclamation.");
      item.status = 'decided';
      item.penalty = penalty;
      item.legal_basis = legalBasis;
      item.decided_by = String(user.id || 'dc');
      item.decided_by_name = user.name || 'Disciplinary Committee';
      item.decided_at = nowIso;
      item.appeal_deadline_at = isoDaysFromNow(7);
    } else if (action === 'appeal') {
      const sid = String(user.studentId || user.institutional_id || '').toLowerCase();
      if (user.role !== 'student' || String(item.student_id || '').toLowerCase() !== sid) {
        throw new Error('Case not found.');
      }
      if (item.status !== 'decided') throw new Error('This decision can no longer be appealed.');
      if (item.appeal_deadline_at && new Date(item.appeal_deadline_at).getTime() < Date.now()) {
        throw new Error('The 7-day appeal period has ended.');
      }
      const grounds = String(payload.grounds || '').trim();
      if (grounds.length < 20) throw new Error('Explain why you are appealing (at least 20 characters).');
      item.status = 'appealed';
      item.appeal_grounds = grounds;
    } else if (action === 'decide_appeal') {
      if (user.role !== 'president') throw new Error('Only the President decides this appeal.');
      if (item.status !== 'appealed') throw new Error('There is no appeal waiting on this case.');
      if (item.can_president_decide === false) {
        throw new Error('You decided the warning appeal that led to this case, so this appeal has to be heard by someone else.');
      }
      const outcome = String(payload.outcome || '').trim();
      const reason = String(payload.reason || '').trim();
      const newPenalty = String(payload.new_penalty || '').trim();
      if (!['upheld', 'changed', 'overturned'].includes(outcome)) throw new Error('Choose: uphold, change or overturn the penalty.');
      if (reason.length < 20) throw new Error('State the reasons for the decision (at least 20 characters).');
      if (outcome === 'changed' && !newPenalty) throw new Error('Write the new penalty.');
      item.status = outcome;
      item.appeal_decision = reason;
      item.appeal_decided_by = String(user.id || 'president');
      item.appeal_decided_by_name = user.name || 'Office of the President';
      item.appeal_decided_at = nowIso;
      if (outcome === 'changed') item.penalty = newPenalty;
    } else {
      throw new Error('Unknown conduct case action.');
    }

    list[idx] = item;
    writeStore(STORAGE_KEYS.CONDUCT_CASES, list);
    return item;
  }

  const statusBadge = (status, role, useDisplay = false) =>
    `<span class="status-badge status-${escapeHtml(useDisplay ? getDisplayStatus(status, role) : status)}">${escapeHtml(getStatusLabel(status, role))}</span>`;
  const urgencyBadge = (urgency) =>
    `<span class="urgency-badge urgency-${escapeHtml(urgency)}">${escapeHtml(urgency)}</span>`;
  const trackBadge = (track, academicLabel = 'Academic', misconductLabel = 'Misconduct') =>
    track === 'disciplinary'
      ? `<span class="badge-track badge-track-misconduct">${misconductLabel}</span>`
      : `<span class="badge-track badge-track-academic">${academicLabel}</span>`;
  const sealedBadge = (c, style = '') =>
    (c && (c.isIdentitySealed || c.isAnonymous)) ? `<span class="badge-sealed"${style ? ` style="${style}"` : ''}>Sealed</span>` : '';
  const renderTimeline = (items, emptyHtml = '<p style="color: var(--text-muted); font-size: 0.88rem;">Nothing recorded yet.</p>') =>
    items && items.length
      ? items.map(item => `
          <div class="timeline-item">
            <div class="timeline-marker"></div>
            <div class="timeline-content">
              <div class="timeline-header">
                <span class="timeline-title">${escapeHtml(item.title)}</span>
                <span class="timeline-time">${escapeHtml(item.time || (item.created_at || '').slice(0, 16).replace('T', ' '))}</span>
              </div>
              <p class="timeline-text">${escapeHtml(item.text || item.description || '')}</p>
            </div>
          </div>
        `).join('')
      : emptyHtml;

  window.AmboCMS = {
    getComplaints,
    syncComplaints,
    syncComplaint,
    getComplaintById,
    addComplaint,
    updateComplaintStatus,
    assignTeacher,
    endorseGradeToRegistrar,
    submitTeacherResponse,
    requestRevision,
    submitVpaaDetermination,
    escalateToAcademicAffairs,
    issueAntiRetaliationOrder,
    jointReferralToDCandCouncil,
    submitDcRecommendation,
    recordCouncilResolution,
    validateCouncilResolution,
    getTeacherNotices,
    getDisciplinaryDecisionsForTeacher,
    teacherAppealDecision,
    promulgatePresidentialDecree,
    remandToDC,
    REMAND_REASONS,
    scheduleHearing,
    minHearingDate,
    returnToHod,
    file7DayAppeal,
    escalateComplaint,
    submitCommitteeDecision,
    declineComplaint,
    markFalseComplaint,
    getLinkedChildren,
    findRelatedCases,
    linkToPrimaryCase,
    unlinkFromPrimaryCase,
    handlerFor,
    withdrawComplaint,
    editComplaint,
    canView,
    canWithdraw,
    isDisciplinary,
    getComplaintsForUser,
    getTeachersForCourse,
    getAccounts,
    adminCreateAccount,
    validateInstitutionalId,
    validateOptionalEmail,
    validateUploadFile,
    MAX_UPLOAD_BYTES,
    ALLOWED_UPLOAD_EXTENSIONS,
    MINUTES_UPLOAD_EXTENSIONS,
    adminChangeRole,
    adminDecideRequest,
    adminSetActive,
    adminUpdateEmail,
    getPendingRoleRequests,
    getAdminLog,
    getCurrentSemester,
    setCurrentSemester,
    assertSemester,
    fetchCurrentSemesterOnServer,
    saveCurrentSemesterOnServer,
    getRoster,
    validateRosterSyntax,
    addRosterEntry,
    removeRosterEntry,
    fetchRosterOnServer,
    addRosterEntryOnServer,
    removeRosterEntryOnServer,
    ROLE_NAMES,
    ASSIGNABLE_ROLES,
    SENSITIVE_ROLES,
    COURSE_TEACHERS,
    ALL_TEACHERS,
    GENDER_CATEGORY,
    getDisplayStatus,
    getStatusLabel,
    buildTrackingStages,
    escapeHtml,
    statusBadge,
    urgencyBadge,
    trackBadge,
    sealedBadge,
    renderTimeline,
    apiRequest,
    submitComplaint,
    uploadAttachment,
    downloadAttachment,
    trackComplaint,
    normalizeReference,
    copyRefButton,
    signIn,
    changePassword,
    activateAccount,
    forgotPassword,
    resetPassword,
    fetchAccounts,
    createAccountOnServer,
    changeRoleOnServer,
    setActiveOnServer,
    updateAccountEmailOnServer,
    issueActivationCode,
    issueTemporaryPassword,
    validatePasswordPolicy,
    showPasswordChangeModal,
    showForcePasswordChangeModal,
    alertDialog,
    confirmDialog,
    promptDialog,
    formDialog,
    isSignedIn,
    getSession,
    homePageFor,
    requestTelegramLink,
    fetchNotificationPrefs,
    saveNotificationPrefs,
    fetchConductData,
    submitConductAction,
    getCurrentUser,
    setCurrentUser,
    logout,
    showToast,
    toggleTheme,
    debounce,
    DEFAULT_COMPLAINTS
  };


  // Which roles may open which page (prototype only; the server checks every action
  // again). Anyone else is sent to their own home page, so no one sees buttons for
  // a job that isn't theirs.
  const PAGE_ROLES = {
    'student_dashboard.html': ['student'],
    'my_complaints.html': ['student'],
    'submit_complaint.html': ['student'],
    'teacher_dashboard.html': ['teacher', 'hod'],
    'teacher_respond.html': ['teacher', 'hod'],
    'admin_dashboard.html': ['hod', 'gender'],
    'admin_all_complaints.html': ['hod', 'vpaa', 'president'],
    'admin_assign.html': ['hod', 'vpaa'],
    'admin_confirm.html': ['hod', 'vpaa'],
    'admin_escalate.html': ['hod', 'vpaa'],
    'committee_dashboard.html': ['dc', 'vpaa', 'president'],
    'committee_decision.html': ['dc'],
    'committee_complaint_details.html': ['dc'],
    'council_resolution.html': ['dc'],
    'student_conduct.html': ['student', 'dc', 'president'],
    'roster.html': ['hod'],
    'sysadmin_dashboard.html': ['sysadmin'],
  };
  function guardPage() {
    const page = window.location.pathname.split('/').pop() || 'index.html';
    const allowed = PAGE_ROLES[page];
    if (!allowed) return true;
    const user = getCurrentUser();
    if (!user) {
      window.location.replace('login.html');
      return false;
    }
    if (allowed.includes(user.role)) return true;
    window.location.replace(HOME_PAGES[user.role] || 'login.html');
    return false;
  }
  guardPage();

  document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    renderNavigation();
    initDraftAutoSave();
    initStudentIdValidator();
    initPWA();
    const current = getCurrentUser();
    if (isSignedIn() && current && current.must_change_password) {
      showForcePasswordChangeModal({
        onSuccess: (updatedUser) => {
          const page = window.location.pathname.split('/').pop() || 'index.html';
          if (page === 'login.html' && updatedUser) {
            window.location.href = homePageFor(updatedUser.role);
          }
        }
      });
    }
  });

})();
