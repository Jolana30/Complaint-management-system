(function () {
  'use strict';

  const STORAGE_KEYS = {
    THEME: 'ambo_cms_theme',
    USER: 'ambo_cms_user',
    COMPLAINTS: 'ambo_cms_complaints',
  };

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
      assignedTeacher: null,
      adminRemark: null,
      teacherReply: null,
      declineReason: null,
      submittedDate: '2026-10-12',
      timeline: [
        { time: '2026-10-12 09:30', title: 'Submitted', text: 'Complaint filed by student Abebe Kebede under Academic Track.' },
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
      studentName: 'Degu Debebe',
      studentId: 'ugr/15670/16',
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
      track: 'misconduct',
      isIdentitySealed: true,
      severity: 'serious',
      urgency: 'critical',
      title: 'Intimidation and Retaliatory Grading Threat',
      message: 'Complainant reports direct threats of academic penalty after raising concerns regarding unauthorized textbook sales in class.',
      status: 'joint_docket',
      assignedTeacher: null,
      adminRemark: 'Gender Directorate and HoD escalated jointly to Disciplinary Committee (ASDC) & University Council.',
      teacherReply: null,
      declineReason: null,
      submittedDate: '2026-10-14',
      timeline: [
        { time: '2026-10-14 11:20', title: 'Submitted (Sealed)', text: 'Misconduct complaint filed under Safe Harbor protection.' },
        { time: '2026-10-14 13:00', title: 'Interim Protection Issued', text: 'Gender Directorate issued Anti-Retaliation Protective Order.' },
        { time: '2026-10-14 14:00', title: 'Joint Referral (ASDC & Council)', text: 'Jointly referred to Disciplinary Committee for adversary hearing and Council for oversight.' }
      ]
    },
    {
      id: 'CMP-106',
      studentName: 'Tigist Alemu',
      studentId: 'ugr/18901/16',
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
      message: 'Student and instructor could not agree on marking criteria for System Design Case Study. Student requested neutral faculty review.',
      status: 'remark_panel',
      assignedTeacher: 'Mr. Eyuel',
      adminRemark: 'HoD convened 3-member neutral faculty remarking panel to evaluate blind exam script.',
      teacherReply: 'I evaluated according to standard rubric; student argues alternate architecture is valid.',
      declineReason: null,
      submittedDate: '2026-10-11',
      timeline: [
        { time: '2026-10-11 10:15', title: 'Submitted', text: 'Academic complaint submitted with Sealed Identity.' },
        { time: '2026-10-12 11:00', title: 'Teacher Defense', text: 'Instructor maintained original mark.' },
        { time: '2026-10-13 14:30', title: 'Neutral Remark Panel Convened', text: 'Department Head convened 3-member neutral faculty panel for binding blind remarking.' }
      ]
    },
    {
      id: 'CMP-108',
      studentName: 'Hawine Tolessa',
      studentId: 'ugr/19220/16',
      department: 'Electrical and Computer Engineering',
      course: 'General',
      category: 'Severe Misconduct / Harassment',
      track: 'misconduct',
      isIdentitySealed: true,
      severity: 'serious',
      urgency: 'critical',
      title: 'Extortion and Sexual Coercion Allegation',
      message: 'Complainant submitted documented voice notes and messages demonstrating coercion in exchange for passing grade in practical laboratory.',
      status: 'sanction_recommended',
      assignedTeacher: null,
      adminRemark: 'ASDC hearing completed. Statutory penalty recommended: 1-Year Suspension & Faculty Reprimand. Transmitted to Council & President.',
      teacherReply: null,
      committeeDecision: 'Substantiated by majority vote. Formal evidence includes digital timestamps and witness confirmations.',
      declineReason: null,
      submittedDate: '2026-10-01',
      timeline: [
        { time: '2026-10-01 16:00', title: 'Safe Harbor Intake', text: 'Gender Directorate received complaint; identity key sealed.' },
        { time: '2026-10-02 09:00', title: 'Protective Order', text: 'Interim order issued: zero faculty contact and neutral proctor assigned.' },
        { time: '2026-10-05 14:00', title: 'ASDC Hearing', text: 'Disciplinary Committee conducted formal inquiry and evaluated respondent defense.' },
        { time: '2026-10-12 11:30', title: 'Sanction Recommended to President', text: 'ASDC formulated finding and submitted recommended decree to University Council & President.' }
      ]
    }
  ];

  function getComplaints() {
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

  function getComplaintById(id) {
    const list = getComplaints();
    return list.find(c => c.id === id) || null;
  }

  function addComplaint(data) {
    const list = getComplaints();
    const nextNumber = 100 + list.length + 1;
    const newId = `CMP-${nextNumber}`;
    const now = new Date();
    const dateStr = now.toISOString().split('T')[0];
    const timeStr = now.toISOString().replace('T', ' ').substring(0, 16);

    const isMisconduct = data.track === 'misconduct' || data.severity === 'serious' || data.category === 'Severe Misconduct / Harassment';
    const track = isMisconduct ? 'misconduct' : 'academic';
    const isIdentitySealed = !!(data.isIdentitySealed || data.isAnonymous);
    const initialStatus = 'pending';

    const timeline = [
      {
        time: timeStr,
        title: isIdentitySealed ? 'Complaint Submitted (Sealed Identity)' : 'Complaint Submitted',
        text: isIdentitySealed
          ? `Complaint registered under Senate Sealed Identity protection. Complainant details masked from faculty.`
          : `Complaint registered by ${data.studentName || 'student'}.`
      }
    ];

    if (track === 'misconduct') {
      timeline.push({
        time: timeStr,
        title: 'Safe Harbor Intake (Gender Directorate)',
        text: 'Routed to Gender Directorate Safe Harbor for preliminary verification and anti-retaliation review.'
      });
    } else {
      timeline.push({
        time: timeStr,
        title: 'Pending Department Review',
        text: 'Awaiting triage and assignment by Department Head Dr. Gemechu.'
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
      isIdentitySealed: isIdentitySealed,
      isAnonymous: isIdentitySealed,
      severity: data.severity || (track === 'misconduct' ? 'serious' : 'normal'),
      urgency: data.urgency || (track === 'misconduct' ? 'critical' : 'medium'),
      title: data.title || 'Untitled Complaint',
      message: data.message || '',
      status: initialStatus,
      assignedTeacher: null,
      adminRemark: track === 'misconduct' ? 'Safe Harbor Intake: Queued for Gender Directorate protective triage.' : null,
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

    if (updates.status) item.status = updates.status;
    if (updates.track) item.track = updates.track;
    if (updates.severity) item.severity = updates.severity;
    if (updates.isIdentitySealed !== undefined) {
      item.isIdentitySealed = updates.isIdentitySealed;
      item.isAnonymous = updates.isIdentitySealed;
    }
    if (updates.assignedTeacher !== undefined) item.assignedTeacher = updates.assignedTeacher;
    if (updates.adminRemark !== undefined) item.adminRemark = updates.adminRemark;
    if (updates.teacherReply !== undefined) item.teacherReply = updates.teacherReply;
    if (updates.teacherAttachment !== undefined) item.teacherAttachment = updates.teacherAttachment;
    if (updates.declineReason !== undefined) item.declineReason = updates.declineReason;
    if (updates.declineReasonType !== undefined) item.declineReasonType = updates.declineReasonType;
    if (updates.committeeDecision !== undefined) item.committeeDecision = updates.committeeDecision;
    if (updates.presidentialDecree !== undefined) item.presidentialDecree = updates.presidentialDecree;
    if (updates.academicDetermination !== undefined) item.academicDetermination = updates.academicDetermination;
    if (updates.incidentDate !== undefined) item.incidentDate = updates.incidentDate;
    if (updates.attachmentName !== undefined) item.attachmentName = updates.attachmentName;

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

  // 1. Department Head: Assign Teacher (with Blind Review if sealed)
  function assignTeacher(id, teacherName, isBlindReview, remark) {
    const blindNotice = isBlindReview ? ' [Blind Review Protocol Active: Student details redacted]' : '';
    return updateComplaintStatus(id, {
      status: 'assigned',
      assignedTeacher: teacherName,
      adminRemark: (remark || 'Assigned to course teacher for academic review.') + blindNotice,
      timelineEvent: {
        title: isBlindReview ? 'Assigned for Blind Remarking' : 'Assigned to Instructor',
        text: `Department Head assigned complaint to ${teacherName}.${isBlindReview ? ' Exam paper redacted for blind evaluation.' : ''}`
      }
    });
  }

  // 2. Department Head: Convene 3-Member Neutral Faculty Remarking Panel
  function conveneRemarkPanel(id, panelRemark) {
    return updateComplaintStatus(id, {
      status: 'remark_panel',
      adminRemark: `3-Member Neutral Panel Convened: "${panelRemark || 'Neutral evaluation convened by Department Head'}"`,
      timelineEvent: {
        title: 'Neutral Remark Panel Convened',
        text: `Department Head convened a 3-member neutral faculty panel to resolve mark dispute via blind evaluation. Majority decision will be binding.`
      }
    });
  }

  // 3. Department Head: Endorse Grade Amendment to Registrar
  function endorseGradeToRegistrar(id, remark) {
    return updateComplaintStatus(id, {
      status: 'resolved',
      adminRemark: `Official Grade Amendment Endorsed: ${remark || 'Department Head signed grade correction slip to Registrar.'}`,
      timelineEvent: {
        title: 'Grade Amendment Endorsed to Registrar',
        text: `Department Head signed official grade correction slip. Transmitted to University Registrar for transcript update. Case resolved.`
      }
    });
  }

  // 4. Department Head or Teacher: Escalate Academic Impasse to Academic Affairs (VPAA)
  function escalateToAcademicAffairs(id, reason) {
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

  // 6. Gender Directorate / HoD: Joint Referral to Disciplinary Committee (ASDC) & University Council
  function jointReferralToASDCandCouncil(id, dossierSummary) {
    return updateComplaintStatus(id, {
      status: 'joint_docket',
      severity: 'serious',
      track: 'misconduct',
      adminRemark: `Joint Referral to ASDC & Council: ${dossierSummary}`,
      timelineEvent: {
        title: 'Joint Referral (ASDC & Council)',
        text: `Dossier jointly submitted to Disciplinary Committee (ASDC) for evidentiary trial hearing and to University Council for executive oversight.`
      }
    });
  }

  // 7. Disciplinary Committee (ASDC): Formulate Statutory Sanction Recommendation
  function submitAsdcRecommendation(id, hearingData) {
    const hearingDate = hearingData.hearingDate || new Date().toISOString().split('T')[0];
    return updateComplaintStatus(id, {
      status: 'sanction_recommended',
      committeeDecision: hearingData.decisionText || hearingData.findings,
      adminRemark: `ASDC Hearing Completed: Recommendation (${hearingData.actionRecommended}) transmitted to University Council & President.`,
      timelineEvent: {
        title: 'Statutory Sanction Recommended to President',
        text: `Hearing concluded on ${hearingDate}. Finding: "${hearingData.findingRuling || 'Substantiated'}". Recommended Statutory Penalty: "${hearingData.actionRecommended}". Transmitted for Presidential Decree.`
      }
    });
  }

  // 8. University President: Promulgate Final Executive Sanction Decree
  function promulgatePresidentialDecree(id, decreeData) {
    return updateComplaintStatus(id, {
      status: 'resolved',
      presidentialDecree: decreeData.decreeText,
      adminRemark: `Presidential Decree Promulgated: ${decreeData.decreeSummary}`,
      timelineEvent: {
        title: 'Presidential Sanction Decree Promulgated',
        text: `University President Prof. Bayisa promulgated official Executive Decree: "${decreeData.decreeSummary}". 7-day appellate window opened.`
      }
    });
  }

  // 9. University President: Remand to ASDC for Re-Hearing
  function remandToASDC(id, remandReason) {
    return updateComplaintStatus(id, {
      status: 'asdc_hearing',
      adminRemark: `Remanded to ASDC by President: "${remandReason}"`,
      timelineEvent: {
        title: 'Case Remanded by President',
        text: `President ordered procedural review: case remanded back to Disciplinary Committee for re-examination. Reason: "${remandReason}"`
      }
    });
  }

  // 10. Student or Faculty: File 7-Day Statutory Right of Appeal
  function file7DayAppeal(id, appealData) {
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
    return jointReferralToASDCandCouncil(id, reason);
  }

  function submitCommitteeDecision(id, decisionData) {
    return submitAsdcRecommendation(id, decisionData);
  }

  function declineComplaint(id, reason) {
    return updateComplaintStatus(id, {
      status: 'declined',
      declineReason: reason,
      timelineEvent: {
        title: 'Declined by Administrator',
        text: `Complaint declined as out-of-scope. Reason: "${reason}"`
      }
    });
  }

  function editComplaint(id, updates) {
    const list = getComplaints();
    const idx = list.findIndex(c => c.id === id);
    if (idx === -1) return null;
    const item = list[idx];
    if (item.status !== 'pending') {
      throw new Error('Complaints can only be edited while in Pending status.');
    }
    if (updates.title) item.title = updates.title;
    if (updates.message) item.message = updates.message;
    if (updates.course) item.course = updates.course;
    if (updates.department) item.department = updates.department;
    if (updates.category) item.category = updates.category;
    if (updates.severity) item.severity = updates.severity;
    if (updates.urgency) item.urgency = updates.urgency;
    if (updates.track) item.track = updates.track;
    if (updates.incidentDate) item.incidentDate = updates.incidentDate;
    if (updates.attachmentName !== undefined) item.attachmentName = updates.attachmentName;
    if (updates.isIdentitySealed !== undefined) {
      item.isIdentitySealed = !!updates.isIdentitySealed;
      item.isAnonymous = !!updates.isIdentitySealed;
    }

    const now = new Date().toISOString().replace('T', ' ').substring(0, 16);
    item.timeline.push({
      time: now,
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
      if (status === 'remark_panel') return 'in_progress';
      if (status === 'joint_docket' || status === 'asdc_hearing' || status === 'gender_triaged') return 'escalated';
      if (status === 'sanction_recommended' || status === 'president_review') return 'escalated';
      if (status === 'academic_appeal') return 'in_progress';
    }
    return status;
  }

  function getStatusLabel(status, userRole) {
    if (userRole === 'student') {
      if (status === 'needs_confirmation' || status === 'assigned') return 'In Review';
      if (status === 'remark_panel') return 'Neutral Panel Review';
      if (status === 'joint_docket' || status === 'asdc_hearing') return 'Under Statutory Inquiry';
      if (status === 'gender_triaged') return 'Safe Harbor Investigation';
      if (status === 'sanction_recommended' || status === 'president_review') return 'Executive Review';
      if (status === 'academic_appeal') return 'Academic Affairs Review';
    }
    if (status === 'needs_confirmation') return 'Needs HoD Confirmation';
    if (status === 'assigned') return 'Assigned to Faculty';
    if (status === 'in_progress') return 'In Progress';
    if (status === 'remark_panel') return 'Neutral Remark Panel';
    if (status === 'gender_triaged') return 'Safe Harbor Protection Active';
    if (status === 'joint_docket') return 'Joint Council & ASDC Docket';
    if (status === 'asdc_hearing') return 'ASDC Adversary Hearing';
    if (status === 'sanction_recommended') return 'Sanction Recommended to President';
    if (status === 'academic_appeal') return 'Under VPAA Academic Appeal';
    if (status === 'president_review') return 'Presidential Appellate Review';
    if (status === 'flagged_investigation') return 'Flagged for Committee Investigation';
    if (status === 'declined') return 'Declined';
    if (status === 'resolved') return 'Resolved & Closed';
    return status.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
  }

  function getCurrentUser() {
    const raw = localStorage.getItem(STORAGE_KEYS.USER);
    if (!raw) return null;
    try {
      return JSON.parse(raw);
    } catch (e) {
      return null;
    }
  }

  function setCurrentUser(user) {
    if (!user) {
      localStorage.removeItem(STORAGE_KEYS.USER);
    } else {
      localStorage.setItem(STORAGE_KEYS.USER, JSON.stringify(user));
    }
  }

  function logout() {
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

    const isStudent = active.role === 'student';
    const isTeacher = active.role === 'teacher';
    const isAdmin = active.role === 'admin' || active.role === 'hod';
    const isGender = active.role === 'gender';
    const isCommittee = active.role === 'committee' || active.role === 'asdc';
    const isPresident = active.role === 'president';

    let roleName = 'Undergraduate Student';
    let idLabel = 'Student ID';
    let idVal = active.studentId || 'ugr/12345/16';
    let deptLabel = 'Department';
    let deptName = active.department || 'Information Technology';

    if (isTeacher) {
      roleName = 'Course Instructor / Faculty';
      idLabel = 'Faculty ID';
      idVal = active.staffId || 'FAC/4891/08';
      deptLabel = 'Department';
      deptName = active.department || 'Information Technology';
    } else if (isAdmin) {
      roleName = 'Department Head (HoD)';
      idLabel = 'Administrator ID';
      idVal = active.staffId || 'HOD/1022/02';
      deptLabel = 'Academic Department';
      deptName = active.department || 'Department of Information Technology';
    } else if (isGender) {
      roleName = 'Director of Gender & Safe Harbor';
      idLabel = 'Directorate ID';
      idVal = active.staffId || 'DIR/5512/03';
      deptLabel = 'Safe Harbor Mandate';
      deptName = 'University Gender Directorate & Anti-Harassment Office';
    } else if (isCommittee) {
      roleName = 'Disciplinary Committee Chair (ASDC)';
      idLabel = 'Committee ID';
      idVal = active.staffId || 'UDC/7710/05';
      deptLabel = 'Statutory Authority';
      deptName = 'Academic Staff Disciplinary Committee (ASDC)';
    } else if (isPresident) {
      roleName = 'University President & Executive';
      idLabel = 'Executive ID';
      idVal = active.staffId || 'EXEC/0001/01';
      deptLabel = 'Executive Authority';
      deptName = 'Office of the President & Vice President for Academic Affairs';
    }

    popover.innerHTML = `
      <div class="telegram-card-header">
        <div class="telegram-user-info">
          <div class="telegram-avatar-badge">${initial}</div>
          <div class="telegram-meta">
            <h3>${active.name}</h3>
            <p>${idVal}</p>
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
        <div class="telegram-detail-row">
          <span class="telegram-label">Full Name</span>
          <span class="telegram-value">${active.name}</span>
        </div>
        <div class="telegram-detail-row">
          <span class="telegram-label">${idLabel}</span>
          <span class="telegram-value" style="font-variant-numeric: tabular-nums;">${idVal}</span>
        </div>
        <div class="telegram-detail-row">
          <span class="telegram-label">Institutional Role</span>
          <span class="telegram-value">${roleName}</span>
        </div>
        <div class="telegram-detail-row">
          <span class="telegram-label">${deptLabel}</span>
          <span class="telegram-value">${deptName}</span>
        </div>
        <div class="popover-notif-box">
          <div style="font-size:0.74rem;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:var(--text-muted);">
            Alerts: Telegram, Brevo Email &amp; SMS
          </div>
          <div style="display:flex;gap:6px;align-items:center;">
            <input type="tel" id="popoverPhoneInput" placeholder="+2519XXXXXXXX" value="${active.phone_e164 || ''}" style="flex:1;padding:6px 8px;font-size:0.8rem;border-radius:6px;border:1px solid var(--border-color);">
            <button type="button" id="popoverSavePhoneBtn" class="btn btn-secondary btn-sm" style="padding:6px 10px;font-size:0.76rem;">Save</button>
          </div>
          <button type="button" id="popoverConnectTgBtn" class="btn btn-primary btn-sm" style="width:100%;justify-content:center;font-size:0.8rem;">
            Connect @AmboCMSBot (Telegram)
          </button>
        </div>
      </div>
    `;

    const closeBtn = document.getElementById('teleCloseBtn');
    if (closeBtn) {
      closeBtn.onclick = (e) => {
        e.stopPropagation();
        closePopover();
      };
    }

    const savePhoneBtn = document.getElementById('popoverSavePhoneBtn');
    if (savePhoneBtn) {
      savePhoneBtn.onclick = async (e) => {
        e.stopPropagation();
        const phoneInput = document.getElementById('popoverPhoneInput');
        const phone = phoneInput ? phoneInput.value.trim() : '';
        const updatedUser = { ...active, phone_e164: phone };
        setCurrentUser(updatedUser);
        const res = await saveNotificationPrefs({ phone_e164: phone, notify_email: true, notify_sms: true, notify_telegram: true });
        showToast(res.ok ? 'Notification phone saved to Supabase.' : 'Phone saved locally (connect Supabase to enable live SMS).', res.ok ? 'success' : 'info');
      };
    }

    const connectTgBtn = document.getElementById('popoverConnectTgBtn');
    if (connectTgBtn) {
      connectTgBtn.onclick = async (e) => {
        e.stopPropagation();
        const res = await requestTelegramLink();
        if (res.ok && res.deep_link) {
          window.open(res.deep_link, '_blank', 'noopener');
          showToast('Opening Telegram Bot deep-link...', 'success');
        } else {
          showToast(res.error || 'Configure TELEGRAM_BOT_TOKEN & Supabase env vars on Vercel to activate 1-click Telegram linking.', 'info', 4500);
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
      const trig = document.getElementById('navProfileTrigger');
      if (trig) trig.classList.add('active');
    }

    function closePopover() {
      popover.classList.remove('open');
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

    let linksHtml = '';

    if (!user) {
      linksHtml += `
        <li><a class="nav-link ${currentPage === 'index.html' ? 'active' : ''}" href="index.html">Home</a></li>
        <li><a class="nav-link ${currentPage === 'submission_guide.html' ? 'active' : ''}" href="submission_guide.html">Workflow Guide</a></li>
      `;
    } else if (user.role === 'student') {
      linksHtml += `
        <li><a class="nav-link ${currentPage === 'index.html' ? 'active' : ''}" href="index.html">Home</a></li>
        <li><a class="nav-link ${currentPage === 'student_dashboard.html' ? 'active' : ''}" href="student_dashboard.html">Dashboard</a></li>
        <li><a class="nav-link ${currentPage === 'my_complaints.html' ? 'active' : ''}" href="my_complaints.html">My Complaints</a></li>
      `;
    } else if (user.role === 'teacher') {
      linksHtml += `
        <li><a class="nav-link ${currentPage === 'index.html' ? 'active' : ''}" href="index.html">Home</a></li>
        <li><a class="nav-link ${currentPage === 'teacher_dashboard.html' ? 'active' : ''}" href="teacher_dashboard.html">Faculty Dashboard</a></li>
      `;
    } else if (user.role === 'admin' || user.role === 'hod') {
      linksHtml += `
        <li><a class="nav-link ${currentPage === 'index.html' ? 'active' : ''}" href="index.html">Home</a></li>
        <li><a class="nav-link ${currentPage === 'admin_dashboard.html' && !window.location.search.includes('view=gender') ? 'active' : ''}" href="admin_dashboard.html">Department Head (HoD)</a></li>
        <li><a class="nav-link ${currentPage === 'admin_all_complaints.html' ? 'active' : ''}" href="admin_all_complaints.html">All Complaints</a></li>
      `;
    } else if (user.role === 'gender') {
      linksHtml += `
        <li><a class="nav-link ${currentPage === 'index.html' ? 'active' : ''}" href="index.html">Home</a></li>
        <li><a class="nav-link ${currentPage === 'admin_dashboard.html' && window.location.search.includes('view=gender') ? 'active' : ''}" href="admin_dashboard.html?view=gender">Gender Safe Harbor</a></li>
        <li><a class="nav-link ${currentPage === 'admin_all_complaints.html' ? 'active' : ''}" href="admin_all_complaints.html">All Complaints</a></li>
      `;
    } else if (user.role === 'committee' || user.role === 'asdc') {
      linksHtml += `
        <li><a class="nav-link ${currentPage === 'index.html' ? 'active' : ''}" href="index.html">Home</a></li>
        <li><a class="nav-link ${currentPage === 'committee_dashboard.html' && !window.location.search.includes('view=executive') ? 'active' : ''}" href="committee_dashboard.html">ASDC Hearing Docket</a></li>
      `;
    } else if (user.role === 'president') {
      linksHtml += `
        <li><a class="nav-link ${currentPage === 'index.html' ? 'active' : ''}" href="index.html">Home</a></li>
        <li><a class="nav-link ${currentPage === 'committee_dashboard.html' && window.location.search.includes('view=executive') ? 'active' : ''}" href="committee_dashboard.html?view=executive">Executive Decrees & Appeals</a></li>
        <li><a class="nav-link ${currentPage === 'admin_all_complaints.html' ? 'active' : ''}" href="admin_all_complaints.html">All Complaints</a></li>
      `;
    }

    navLinksContainer.innerHTML = linksHtml + `
      <li><a class="nav-link ${currentPage === 'track_complaint.html' ? 'active' : ''}" href="track_complaint.html">Track Case</a></li>
    `;

    if (userBadgeContainer) {
      if (user && currentPage !== 'login.html') {
        const initial = (user.name || 'U').charAt(0).toUpperCase();
        const profilePillHtml = `
          <button type="button" id="navProfileTrigger" class="nav-profile-pill" aria-label="Open Profile Details" title="Click to view credentials">
            <span class="nav-profile-avatar">${initial}</span>
            <span>${user.name}</span>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="6 9 12 15 18 9"></polyline>
            </svg>
          </button>
        `;

        userBadgeContainer.innerHTML = `
          ${profilePillHtml}
          <select id="quickDemoSwitch" class="nav-user-select" title="Active Account & Role (Click to switch demo role)">
            <option value="student" ${user.role === 'student' ? 'selected' : ''}>Abebe (Student)</option>
            <option value="teacher" ${user.role === 'teacher' ? 'selected' : ''}>Mr. Eyuel (Teacher)</option>
            <option value="admin" ${user.role === 'admin' || user.role === 'hod' ? 'selected' : ''}>Dr. Gemechu (HoD)</option>
            <option value="gender" ${user.role === 'gender' ? 'selected' : ''}>Sister Aster (Gender Directorate)</option>
            <option value="committee" ${user.role === 'committee' || user.role === 'asdc' ? 'selected' : ''}>Dr. Daniel (ASDC Chair)</option>
            <option value="president" ${user.role === 'president' ? 'selected' : ''}>Prof. Bayisa (President / VPAA)</option>
          </select>
          <button class="nav-logout-btn" id="logoutBtn" title="Log out">Logout</button>
        `;
        const logoutBtn = document.getElementById('logoutBtn');
        if (logoutBtn) logoutBtn.addEventListener('click', logout);
        setupTelegramPopover(user);
      } else {
        userBadgeContainer.innerHTML = `
          <select id="quickDemoSwitch" class="nav-user-select" title="Select demo profile">
            <option value="" disabled selected>Select Demo Role ▾</option>
            <option value="student">Abebe (Student)</option>
            <option value="teacher">Mr. Eyuel (Teacher)</option>
            <option value="admin">Dr. Gemechu (Department Head)</option>
            <option value="gender">Sister Aster (Gender Directorate)</option>
            <option value="committee">Dr. Daniel (ASDC Chair)</option>
            <option value="president">Prof. Bayisa (President / VPAA)</option>
          </select>
          <a class="nav-login-btn ${currentPage === 'login.html' ? 'active' : ''}" href="login.html">Sign In</a>
        `;
        setupTelegramPopover(null);
      }

      const demoSelect = document.getElementById('quickDemoSwitch');
      if (demoSelect) {
        demoSelect.addEventListener('change', (e) => {
          switchDemoRole(e.target.value);
        });
      }
    }
  }

  const DEMO_USERS = {
    student: {
      id: 1,
      name: 'Abebe Kebede',
      role: 'student',
      email: 'abebe.k@student.ambo.edu.et',
      studentId: 'ugr/12345/16',
      department: 'Information Technology'
    },
    teacher: {
      id: 2,
      name: 'Mr. Eyuel',
      role: 'teacher',
      email: 'eyuel.t@staff.ambo.edu.et',
      staffId: 'FAC/4891/08',
      department: 'Information Technology',
      courses: ['SAD', 'IP', 'DSA']
    },
    admin: {
      id: 3,
      name: 'Dr. Gemechu',
      role: 'admin',
      title: 'Department Head',
      email: 'gemechu.d@staff.ambo.edu.et',
      staffId: 'HOD/1022/02',
      department: 'Information Technology'
    },
    gender: {
      id: 4,
      name: 'Sister Aster',
      role: 'gender',
      title: 'Director of Gender & Safe Harbor',
      email: 'gender.office@ambo.edu.et',
      staffId: 'DIR/5512/03',
      department: 'Gender Directorate & Safe Harbor'
    },
    committee: {
      id: 5,
      name: 'Dr. Daniel',
      role: 'committee',
      title: 'Chair, Disciplinary Committee (ASDC)',
      email: 'asdc.chair@ambo.edu.et',
      staffId: 'UDC/7710/05',
      jurisdiction: 'Academic Staff Disciplinary Committee (ASDC)'
    },
    president: {
      id: 6,
      name: 'Prof. Bayisa',
      role: 'president',
      title: 'University President & Executive',
      email: 'president@ambo.edu.et',
      staffId: 'EXEC/0001/01',
      jurisdiction: 'Office of the President & Academic Affairs'
    }
  };

  function switchDemoRole(role) {
    if (!DEMO_USERS[role]) return;
    setCurrentUser(DEMO_USERS[role]);
    showToast(`Switched to demo role: ${DEMO_USERS[role].name} (${role.toUpperCase()})`, 'success', 2000);
    setTimeout(() => {
      if (role === 'student') window.location.href = 'student_dashboard.html';
      else if (role === 'teacher') window.location.href = 'teacher_dashboard.html';
      else if (role === 'admin') window.location.href = 'admin_dashboard.html';
      else if (role === 'gender') window.location.href = 'admin_dashboard.html?view=gender';
      else if (role === 'committee') window.location.href = 'committee_dashboard.html';
      else if (role === 'president') window.location.href = 'committee_dashboard.html?view=executive';
    }, 280);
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

    const monitoredFields = ['department', 'courseName', 'complaintTitle', 'urgency', 'complaintMessage'];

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

    const saveDraftDebounced = debounce(() => {
      const draft = {};
      monitoredFields.forEach(field => {
        const el = document.getElementById(field);
        if (el) draft[field] = el.value;
      });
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

    const pattern = /^ugr\/\d{5}\/\d{2}$/i;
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
    const isMisc = track === 'misconduct';
    const stages = isMisc
      ? [
          { key: 'intake', label: 'Safe Harbor Intake' },
          { key: 'protection', label: 'Gender Directorate Review' },
          { key: 'asdc', label: 'ASDC & Council Hearing' },
          { key: 'decree', label: 'Presidential Decree' }
        ]
      : [
          { key: 'submitted', label: 'Submitted' },
          { key: 'triage', label: 'HoD Triage & Assignment' },
          { key: 'review', label: 'Faculty / Panel Review' },
          { key: 'endorsed', label: 'Registrar Endorsed / Closed' }
        ];

    let stepIdx = 0;
    if (isMisc) {
      if (status === 'gender_triaged') stepIdx = 1;
      else if (['joint_docket', 'asdc_hearing', 'escalated', 'committee_review', 'sanction_recommended'].includes(status)) stepIdx = 2;
      else if (['resolved', 'president_review', 'declined'].includes(status)) stepIdx = 3;
    } else {
      if (status === 'assigned') stepIdx = 1;
      else if (['in_progress', 'needs_confirmation', 'remark_panel', 'academic_appeal'].includes(status)) stepIdx = 2;
      else if (['resolved', 'declined'].includes(status)) stepIdx = 3;
    }

    return stages.map((s, idx) => ({
      ...s,
      state: idx < stepIdx ? 'completed' : idx === stepIdx ? ((status === 'resolved' || status === 'declined') ? 'completed' : 'current') : 'pending'
    }));
  }

  async function apiRequest(path, options = {}) {
    const user = getCurrentUser();
    const headers = { 'Content-Type': 'application/json', ...(options.headers || {}) };
    const jwt = localStorage.getItem('ambo_cms_jwt');
    if (jwt) headers['Authorization'] = `Bearer ${jwt}`;
    else if (user && user.role) headers['X-Demo-Role'] = user.role;

    try {
      const resp = await fetch(path, { ...options, headers });
      const data = await resp.json().catch(() => ({}));
      return { ok: resp.ok && data.ok !== false, status: resp.status, ...data };
    } catch (err) {
      return { ok: false, status: 0, error: err && err.message ? err.message : 'Network unavailable' };
    }
  }

  async function trackComplaint(id, pin = '') {
    const query = `api/complaints/track.php?id=${encodeURIComponent(id)}${pin ? '&pin=' + encodeURIComponent(pin) : ''}`;
    const apiRes = await apiRequest(query, { method: 'GET' });
    if (apiRes.ok && apiRes.tracking) {
      return { ok: true, source: 'api', tracking: apiRes.tracking };
    }

    const local = getComplaintById(id);
    if (!local) {
      return { ok: false, error: apiRes.error || `No complaint found for ${id}.` };
    }

    const track = local.track || (local.severity === 'serious' ? 'misconduct' : 'academic');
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
        timeline: local.timeline || [],
        notifications: []
      }
    };
  }

  async function requestTelegramLink() {
    return apiRequest('api/telegram/link.php', { method: 'POST', body: '{}' });
  }

  async function saveNotificationPrefs(prefs) {
    return apiRequest('api/notifications/preferences.php', {
      method: 'POST',
      body: JSON.stringify(prefs)
    });
  }

  window.AmboCMS = {
    getComplaints,
    getComplaintById,
    addComplaint,
    updateComplaintStatus,
    assignTeacher,
    conveneRemarkPanel,
    endorseGradeToRegistrar,
    escalateToAcademicAffairs,
    issueAntiRetaliationOrder,
    jointReferralToASDCandCouncil,
    submitAsdcRecommendation,
    promulgatePresidentialDecree,
    remandToASDC,
    file7DayAppeal,
    escalateComplaint,
    submitCommitteeDecision,
    declineComplaint,
    editComplaint,
    getDisplayStatus,
    getStatusLabel,
    buildTrackingStages,
    apiRequest,
    trackComplaint,
    requestTelegramLink,
    saveNotificationPrefs,
    getCurrentUser,
    setCurrentUser,
    switchDemoRole,
    logout,
    showToast,
    toggleTheme,
    debounce,
    DEMO_USERS,
    DEFAULT_COMPLAINTS
  };

  document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    renderNavigation();
    initDraftAutoSave();
    initStudentIdValidator();
    initPWA();
  });

})();
