# Ambo University CMS — Team Architecture & Workflow Guide
> **Purpose**: A quick, unified reference for the entire dev team so everyone understands the user roles, system rules, and the two complaint lifecycles.

---

## 1. Quick Summary: How the System Works in 30 Seconds

1. **Two Different Tracks**:
   * **Academic Track** (Grades, tests, attendance) $\rightarrow$ Handled by the **Teacher** and **Department Head (HoD)**.
   * **Misconduct Track** (Harassment, threats, bribery) $\rightarrow$ Handled by **Gender Directorate**, **Disciplinary Committee (ASDC)**, and the **President**.
2. **The Identity Sealing Rule**:
   * Students **must log in** (so random internet trolls cannot submit fake reports).
   * But students can turn on **"Sealed Identity"** so the accused teacher **never sees their name or ID**, preventing grading retaliation.
3. **The Authority Rule**:
   * Department Heads can only give warnings or convenes grade remark panels.
   * **Only the University President** has the legal power to suspend, fine, or dismiss staff.

---

## 2. Diagram 1: Who Does What (The 6 Roles)

```mermaid
flowchart TD
    Student["👤 Student (Abebe)\n• Files complaints (Academic / Misconduct)\n• Can seal identity (Blind Review)\n• 7-day statutory right to appeal"]
    
    HoD["🏛️ Department Head (Dr. Gemechu)\n• Reviews academic complaints\n• Assigns instructor (Blind if sealed)\n• Convenes 3-member neutral remark panel\n• Signs off grade amendments to Registrar"]
    Teacher["👨‍🏫 Teacher (Mr. Eyuel)\n• Re-checks exam papers & criteria\n• Proposes grade fix (requires HoD sign-off)\n• Submits written defense\n• CANNOT see sealed student ID"]
    
    Gender["⚖️ Gender Directorate (Sister Aster)\n• Safe harbor intake for misconduct\n• Issues interim anti-retaliation orders\n• Coordinates joint dossier with Council & ASDC"]
    ASDC["📜 Disciplinary Committee (Dr. Daniel)\n• Sole trial authority: conducts hearings\n• Examines respondent written defense & witnesses\n• Recommends statutory sanctions"]
    Council["🏛️ University Council\n• Institutional policy oversight\n• Jointly informed from Day 1\n• Deliberates ASDC sanction findings"]
    
    VPAA["📘 Academic Affairs (VPAA / Dean)\n• Adjudicates 7-day academic appeals\n• Resolves departmental grade deadlocks\n• Directs Registrar transcript updates"]
    President["🎓 University President (Prof. Bayisa)\n• Promulgates binding Sanction Decrees\n• Can remand flawed cases to ASDC\n• Adjudicates 7-day misconduct appeals"]

    Student -->|"Academic / Exam Issue"| HoD
    Student -->|"Misconduct / Harassment"| Gender
    
    HoD <-->|"Assign review & propose fix"| Teacher
    HoD -->|"Serious ethics breach"| Gender
    
    Gender -->|"Joint Dossier (Day 1)"| ASDC
    Gender -->|"Joint Dossier (Day 1)"| Council
    
    ASDC -->|"Statutory Findings & Recommendation"| Council
    Council -->|"Formal Endorsement"| President
    President -->|"Final Executive Sanction Decree"| Student
    
    Student -.->|"7-day academic appeal"| VPAA
    Student -.->|"7-day misconduct appeal"| President
    Teacher -.->|"7-day academic impasse appeal"| VPAA
    Teacher -.->|"7-day sanction decree appeal"| President
```

---

## 3. Diagram 2: The Two Complaint Lifecycles

```mermaid
flowchart LR
    subgraph TrackA["PATH 1: Academic Issues (Grades, Attendance, Tests)"]
        direction TB
        A1["1. Student Submits Issue\n(Open or Sealed Identity 🔒)"] --> A2["2. Dept Head Reviews\nAssigns Course Teacher (Blind)"]
        A2 --> A3["3. Teacher Reviews\nExamines exam paper & criteria"]
        A3 --> A4{"HoD Decision"}
        A4 -->|"Grade Corrected"| A5["4. HoD Signs Off\nRegistrar updates grade ✅"]
        A4 -->|"Still Disputed"| A6["Convene 3-Member\nNeutral Remark Panel"]
        A6 --> A5
        A5 --> A7["5. 7-Day Appeal Window\nTo Academic Affairs (VPAA) 📘"]
    end

    subgraph TrackB["PATH 2: Serious Misconduct (Harassment, Extortion, Intimidation)"]
        direction TB
        B1["1. Student Submits Issue\n(Safe Harbor / Sealed 🔒)"] --> B2["2. Gender Directorate Safe Harbor\nIssues Anti-Retaliation Order"]
        B2 --> B3["3. Joint Referral (Day 1)\nASDC Hearing + Council Oversight"]
        B3 --> B4["4. ASDC Adversary Hearing\nHears defense & recommends sanction"]
        B4 --> B5["5. President Promulgates Decree\n(Fine, Suspension, or Dismissal ⚖️)"]
        B5 --> B6["6. 7-Day Appeal Window\nPresidential Appellate Panel"]
    end
```

---

## 4. Role Responsibility Cheat Sheet (For Frontend & Backend Devs)

| Role | Primary Dashboard | What They CAN Do | What They CANNOT Do |
| :--- | :--- | :--- | :--- |
| **Student** | `student_dashboard.html` | • Submit complaint (Academic vs Misconduct)<br>• Turn on identity sealing (Blind review)<br>• Track real-time progress & SLA<br>• File 7-day appeal to VPAA / President | • Cannot file anonymously without login<br>• Cannot edit after review starts |
| **Teacher** | `teacher_dashboard.html` | • View assigned course complaints<br>• Review exam scripts & marking keys<br>• Propose grade fix to HoD<br>• Request 3-member neutral remark panel | • **Cannot see student name/ID if sealed**<br>• Cannot close complaints on their own<br>• Cannot alter official marks without HoD |
| **Dept Head (HoD)** | `admin_dashboard.html` | • Assign teachers (Blind remarking if sealed)<br>• Convene 3-member neutral remark panels<br>• Endorse grade fixes to Registrar<br>• Refer misconduct to Gender & ASDC | • Cannot dismiss faculty or fine salary<br>• Cannot adjudicate sexual harassment (must refer) |
| **Gender Director** | `admin_dashboard.html?view=gender` | • Receives sealed student complaints<br>• Issues anti-retaliation protective orders<br>• Joint referral to ASDC & Council | • Does not alter academic course grades |
| **ASDC Chair** | `committee_dashboard.html` | • Sole trial body: conducts inquiry hearings<br>• Records minutes & evaluates evidence<br>• Recommends statutory sanctions to President | • Cannot issue final punishment on its own (must submit recommendation) |
| **President & VPAA**| `committee_dashboard.html?view=executive` | • VPAA: Adjudicates 7-day academic appeals<br>• President: Promulgates Sanction Decrees<br>• Remands flawed cases back to ASDC | • President does not triage routine grade complaints |

---

## 5. Golden Rules for Our Codebase

1. **No Helpdesk Language**: Don't use buttons like "Close Ticket", "Escalate Ticket", or "Ticket Support". Use university terms: `Assign Reviewer`, `Refer to ASDC`, `Endorse Grade`, `Promulgate Decree`.
2. **Never Show Sealed Complainant to Faculty**: If `complaint.isIdentitySealed === true`, the teacher view must strictly display:
   ```html
   <span class="badge-sealed">🔒 Sealed Identity</span> Verified Enrolled Student
   ```
3. **No Phantom Dismissals**: Unit heads cannot dismiss a teacher. Dismissals and salary deductions only happen when the President signs an executive decree.
4. **Mobile First**: All touch buttons must be at least `44px` tall, and input fields must use `font-size: 16px !important` on mobile to prevent iOS Safari auto-zoom.
