# Ambo CMS — Complete Project Knowledge (what, how, and why)

> **For the AI reading this file.** This describes a web app built by a student team at Ambo University, Ethiopia: the *Ambo University Student-to-Teacher Complaint Management System* ("Ambo CMS"). The person asking you questions is probably a friend of the team looking at the app. They may ask what a page or button does, why a rule exists, how something was built, or why the team chose one way over another. Answer from this document, and explain the reasons, which are written next to each decision. If the answer isn't here, say so instead of guessing. Keep answers friendly and plain.
>
> **Up to date as of 7 December 2026** (last code change: "One Decline button; plainer endorse wording", merged 7 Dec).

---

## Contents

1. The project at a glance
2. The problem it solves
3. Ten principles behind every decision
4. The roles: who logs in and why each exists
5. How a complaint moves (both tracks, appeals, false complaints)
6. Status words
7. Every page and every button
8. Signing in and accounts
9. Notifications (Telegram, SMS, email)
10. Privacy and security
11. Design: how it looks and why
12. Technical architecture
13. History: how the project got here (decision log)
14. Research and legal basis
15. Known gaps, open items and outdated documents
16. Glossary
17. FAQ: the "why" questions people ask

---

## 1. The project at a glance

| | |
| :--- | :--- |
| **What** | A web app where students file complaints about a teacher, and the right university offices handle them with deadlines, written reasons and an audit trail. |
| **For** | Ambo University (Institute of Technology). Built as a team software engineering project; the 25% milestone was defended in October 2026. |
| **Two tracks** | **Academic** (grades, exams, attendance) and **Disciplinary** (harassment, bribery, threats). |
| **Roles** | 8 that log in: Student, Teacher, Head of Department, Gender Directorate, Disciplinary Committee, VPAA, President, System Administrator. Two bodies with no login: the University Council and the Registrar. |
| **Built with** | HTML, CSS and plain JavaScript pages; a PHP 8 API; Supabase (PostgreSQL database, file storage, logins); hosted on Vercel. Notifications by Telegram bot, SMS and Gmail. |
| **Works offline-ish** | Installable on a phone like an app (PWA). |
| **Demo mode** | Every page also runs on sample data in the browser, with one-click role buttons, so anyone can try every role without accounts. |
| **Code** | github.com/Jolana30/Complaint-management-system (changes go in through pull requests; 7 merged so far in December). |

---

## 2. The problem it solves

Before, a student with a wrong grade or a teacher who harassed them had to "go and talk to the department". That has problems:

* **Fear.** The student may be afraid the teacher will find out and retaliate.
* **No record.** Nothing proves the complaint was made, who saw it, or when.
* **No deadline.** A complaint can sit until grades are final and it's too late.
* **Wrong people decide.** Sometimes the person complained about is the one who decides (e.g. a Head of Department who also teaches the course).
* **No reasons.** Students get "no" without being told why, so they can't appeal properly.

Ambo CMS fixes each of these: sealed identity, an audit trail nobody can edit, deadlines on every step, conflict-of-interest rules, and a written-facts requirement on every decline.

---

## 3. Ten principles behind every decision

These explain almost every "why" question.

1. **The person complained about never controls the complaint.** That's why disciplinary cases skip the department, why a complaint naming the HoD goes to the VPAA, and why an appeal is never heard by the office that made the decision.
2. **Every "no" comes with facts.** A decline needs at least 30 characters of facts the student will read, so they understand and can appeal.
3. **Protect the student, but stay fair to the teacher.** Students can hide their name from the teacher; teachers still get to answer, and are always told the final decision about them.
4. **Use the university's real structure and words.** No invented bodies (no "Senate Code", no "Ombudsperson", no Dean roles), and no helpdesk words like "ticket". The team decided not to add roles the university doesn't already have.
5. **Only real authority can punish.** Only the President's decree suspends, fines or dismisses staff. The Committee only recommends.
6. **Nothing can be secretly changed.** Every action is logged with a hash chain; the admin log can't be edited or deleted, even by admins.
7. **The server decides, not the browser.** The page only *asks* for an action; the PHP API checks the role, the case's current status and the rules before doing it. Buttons are hidden for actions the API would refuse, so nobody clicks something that fails.
8. **Built for Ambo students' real lives.** Students rarely open their university email, so the system uses Telegram and SMS, and logins use codes sent to phones. Pages are designed for phones first.
9. **Plain, kind wording.** Students are often anxious when filing. Text says what happened, what happens next and by when.
10. **Calm, trustworthy design.** It should feel like an official record, not a flashy app (see section 11).

---

## 4. The roles

### Who logs in

| Role (internal key) | Main page | Can | Cannot | Why it's designed this way |
| :--- | :--- | :--- | :--- | :--- |
| **Student** (`student`) | Student Dashboard | File a complaint and name the teacher; seal identity; track; edit while pending; withdraw an academic complaint; appeal within 7 days | File without logging in; withdraw a disciplinary complaint | Login stops fake/spam complaints and lets false complaints be traced. Sealing hides them from the teacher only. |
| **Teacher** (`teacher`) | Faculty Dashboard | See academic complaints about them **after** the HoD sends them on; respond with evidence; see the final decision of a disciplinary case about them and submit a 7-day appeal to the President directly from their dashboard | See a sealed student's name; see any disciplinary case file; appeal before a final decision is issued | Seeing disciplinary cases could expose victims and witnesses; teachers still appeal their final penalty online after the decision is sent to them. |
| **Head of Department** (`hod`) | HoD Dashboard | Triage academic complaints; confirm/correct the teacher named; endorse resolutions; decline (not upheld / needs student identity / false accusation); refer to the Disciplinary Committee; keep the semester's course list | Handle a complaint naming themselves; see disciplinary cases | The HoD knows the courses and teachers, so is the natural first stop for academic issues. |
| **Gender Directorate** (`gender`) | Gender-Related Cases | Read gender-related disciplinary cases | Act on any case | The university wants them informed on gender-based cases, but the Committee runs the case. |
| **Disciplinary Committee** (`dc`) | Conduct Cases | Hear disciplinary cases about staff **and students**; recommend a penalty; record the University Council's decision and signed minutes and send to the President; return academic matters to the HoD; decide student conduct cases (repeated false complaints) | Issue a staff penalty itself | Investigation and punishment are separated: the Committee recommends, Council decides, President decrees. |
| **VPAA** — Vice President for Academic Affairs (`vpaa`) | My Cases | Academic side: does the HoD's job on a complaint naming the HoD; decides academic appeals and false-complaint warning appeals | Decide an appeal against its own decision (that goes to the President); see disciplinary cases | Split from the President on 7 Dec so one person is never on both sides of an appeal. |
| **President** (`president`) | My Cases | Disciplinary side: issues the decree after the Committee forwards the Council's decision; sends a case back for a new hearing; decides disciplinary appeals, student conduct appeals, and appeals against VPAA decisions | Triage ordinary academic complaints | Only the President has the legal power to punish staff. Sees every case. |
| **System Administrator** (`sysadmin`) — University ICT | Accounts & Roles | Create accounts, start accounts with activation codes, change roles, set the current semester, help with course lists | **See any complaint**; change their own role; approve their own request | IT runs the system, not the cases. Giving the Committee, VPAA, President or admin roles needs a **second** administrator to approve. |

Old internal names you may see in old code or audit entries: `admin` = HoD, `committee` / `asdc` = Disciplinary Committee, `misconduct` = disciplinary track. The VPAA used to share the `president` account until 7 Dec.

### Who doesn't log in (and why)

* **University Council** — meets rarely and decides by signed minutes. The Disciplinary Committee types in the Council's decision, uploads the signed minutes, and sends the case to the President, which keeps a real record without giving a whole council accounts.
* **Registrar** — just needs to be told about grade changes; it doesn't decide anything in this process. The HoD keeps the course–teacher list instead, imported from the Registrar's spreadsheet.

---

## 5. How a complaint moves

### 5.1 The two tracks

The student picks the track when filing:

* **Academic & Assessment** — grades, exam marks, lab marks, attendance calculation.
* **Ethics & Misconduct (Disciplinary)** — harassment, sexual or gender-based abuse, intimidation, extortion/bribery, threats of retaliatory grading. The form tells the student: "Goes straight to the Disciplinary Committee; the teacher is not told."

**Why two tracks?** A wrong mark and sexual harassment need completely different handling. Sending harassment through the department would alert the teacher and colleagues, which is unsafe. Until 2 Dec the HoD triaged everything; the team changed that so disciplinary cases go straight to the Committee.

### 5.2 Academic track

1. **Student files**, choosing the department, course and the **teacher concerned** (a course can have two teachers, so the student names the right one).
2. **HoD triage — "Check & Send On".** The HoD ticks that the student is enrolled, that the named teacher really teaches this course (checked against the course list), and that it's a valid academic complaint. They can correct the teacher, turn on **blind review** (hide the student's name on the exam script), and write instructions.
   * If the complaint **names the department's own HoD**, the **VPAA** does this step instead, and the HoD answers it as the teacher.
3. **Teacher responds** with evidence and one finding: propose a score change / keep the original mark / keep it in progress.
4. **HoD decides:**
   * **Endorse Resolution** → case **Resolved**; the Registrar is told about any grade change.
   * **Ask Teacher to Revise** → back to the teacher.
   * **Decline…** → *Not upheld*, *Needs student identity* (for sealed individual issues that cannot be checked anonymously, inviting the student to re-submit unsealed with no warning), or *False accusation* (see 5.5).
   * **Escalate to Academic Affairs (VPAA)** → for a deadlock between HoD and teacher.
   * **Refer to the Disciplinary Committee** → if it turns out to be misconduct.
5. **7 days to appeal.**

The student may **withdraw** an academic complaint at any point before it's closed (it can't be reopened, but they can file a new one).

### 5.3 Disciplinary track

1. **Student files** → goes straight to the **Disciplinary Committee**. The teacher is never shown it. If marked gender-related, the Gender Directorate can read it.
2. **Committee intake:** **Schedule Hearing**, **Return to HoD** (if it's really academic, with a reason), or **Decline** (with facts).
3. **Hearing**, then the Committee records the **finding** (Upheld / Partly upheld / Not upheld) and **recommends a penalty** (written warning & file reprimand / 1-semester suspension without pay / 1-year suspension & academic demotion / dismissal / no penalty). It confirms both sides were heard. → sent to the University Council.
4. **Council decision:** the Disciplinary Committee records whether the Council **kept, increased or decreased** the penalty, the meeting date, minute number, reason, uploads the **signed minutes**, and forwards the case to the President.
5. **President:** **Endorse & Issue Decree** (the teacher is notified of the decision) or **Send Back for a New Hearing** with a reason from a list (someone wasn't heard / evidence missed / new evidence / penalty doesn't match findings / procedure not followed / other, in own words). A sent-back case gets **48 hours for the Committee to set the new hearing date**, which then becomes the deadline.
6. **7 days to appeal** to the President.

**Disciplinary complaints can't be withdrawn**, because misconduct affects the whole campus and the university must see it through. (Decided 2 Dec.)

**Why the chain Committee → Council → President?** It mirrors the real university: the Committee investigates and recommends, the Council has the say on the penalty, and only the President can legally impose it. The President sees the case only after the Council has spoken.

### 5.4 Appeals: who hears what

The rule: **an appeal is never decided by the office that made the decision.**

| Decision appealed | Heard by |
| :--- | :--- |
| HoD's academic decision | VPAA |
| VPAA's academic decision (complaint named the HoD) | President |
| False-complaint warning | VPAA (President if the VPAA handled the complaint) |
| Disciplinary decree (student) | President |
| Disciplinary decree (teacher) | President (teacher appeals from their Faculty Dashboard within 7 days after receiving the final decision) |
| Student conduct case penalty | President — but not anyone who confirmed the warnings behind it |

Appeals must be filed within **7 days** of the decision, with grounds.

### 5.5 Declining and false complaints

There is **one "Decline…" button** that opens a panel with two choices (changed 7 Dec — before, two buttons sat side by side and the difference only showed later):

* **Not upheld** — the complaint fails but was made in good faith. **No warning.** Two reasons: *not enough evidence* (the student may submit again with proof) or *not something this system handles*.
* **False accusation** — the student knew it was untrue. **Disabled until staff have attached proof** (e.g. the original exam paper), and the panel says why. Gives the student a **warning**.

Both require typed **facts (at least 30 characters)** that the student reads.

Warning rules:

| | |
| :--- | :--- |
| When it counts | Only once **confirmed**: the 7-day appeal passed unused, or the appeal was refused. |
| Expiry | Stops counting **one academic year** after confirmation; the record is kept. |
| Two active warnings | A **student conduct case** opens for the Disciplinary Committee, which decides the penalty under Ambo University's rules and the Ethiopian Higher Education Proclamation, naming the rule. Appealable to the President within 7 days. |

**Why?** False accusations can ruin a teacher's career, so they need a consequence. But honest students must not be scared off, so "not upheld" carries no penalty, a false-accusation finding needs real proof, one warning isn't enough, and everything is appealable. The filing form says this upfront in the declaration the student ticks.

### 5.6 Deadlines

* Academic steps: **72 hours**. Disciplinary steps: **48 hours**.
* Appeals: **7 days**.
* After a send-back: **48 hours** to set the new hearing date.
* A daily job (6:00 UTC) checks deadlines and sends overdue reminders to whoever acts next.

---

## 6. Status words

| Status shown | Meaning |
| :--- | :--- |
| Pending | Filed, waiting for the HoD (or VPAA) |
| Assigned | Sent to the teacher |
| In Progress | Teacher working on it |
| Needs Confirmation | Teacher answered; HoD must endorse or send back |
| Academic Appeal | With the VPAA (or President) |
| With the Disciplinary Committee | Intake or hearing |
| Penalty recommended | Waiting for the Council |
| Council decided | Waiting for the President |
| President review | A disciplinary appeal |
| Resolved | Closed with a decision |
| Declined | Not upheld or false accusation |
| Withdrawn | Withdrawn by the student |

Internal keys (`dc_intake`, `sanction_recommended`, …) are never shown to users; screens and messages use these plain words.

---

## 7. Every page and every button

### On every page
* **Logo** → home. **Sun/moon switch** → light/dark theme. **☰** (phone) → menu.
* **Name pill** (top right) → profile card: name, ID, role, department, and alerts: type a phone number (+2519…) and **Save** for SMS; **Connect Telegram** opens the @AmboCMSBot bot so updates arrive in Telegram.
* **Track Case** in the menu — students and visitors only (staff open cases from their dashboards).
* Menu per role: Student — Home, Dashboard, My Complaints. Teacher — Faculty Dashboard. HoD — HoD dashboard, All Complaints, Course List. Gender — Gender-Related Cases. Committee — Conduct Cases. VPAA/President — My Cases, All Complaints. Sysadmin — Accounts & Roles, Course Lists (no complaint pages at all).
* A small **copy icon** next to every case reference copies it.

### Home (`index.html`)
* **File a Complaint / Access CMS Portal / File Confidential Report** → sign in.
* **How It Works / Read the Guide / How Cases Are Solved / Disciplinary Protocol** → Submission Guide.
* **‹ ›** → slides about early marking problems, sealed identity, tracking, and zero tolerance for misconduct.
* **"Sign In by Role (Demo)"** cards → sign-in with that role picked.
* Logged in, it shows your own shortcuts and active cases.

### Sign in (`login.html`)
Two tabs side by side, so a first-time student doesn't hunt for a link:
* **Sign in** — student or staff ID + password.
* **First time here** — ID + the **activation code** you received + choose a password (twice) → **Set my password and sign in**. The page says plainly: never use your university portal password here.
* Forgotten password? Ask your department for a new activation code.
* **Demo buttons** (Student, Teacher, Dept Head, Gender Directorate, Disciplinary Committee, VPAA, President, System Administrator) — sign in instantly as that role with sample data. They stop working on the live production site.

### Submission Guide (`submission_guide.html`)
Steps, valid vs. out-of-scope complaints, how long each step takes. **Proceed to Submit Complaint**.

### Student Dashboard (`student_dashboard.html`)
**Submit Complaint**, **View Case Details →** (the highlighted case), **View Full History**; per case **View Case →**, **Edit** (pending only), **Appeal** (within 7 days).

### File a Complaint (`submit_complaint.html`)
Name, student ID, **track**, **🔒 Seal my identity**, department, course, **teacher concerned**, incident date, title, urgency, severity, category, description, optional evidence, and the **declaration** (true and in good faith; false complaints can be penalised; honest ones that fail are not). Saves a draft automatically.
* **Submit Complaint →** → shows the random reference (e.g. `AMB-7K3Q-X9PD`).
* **Copy Reference**, **View My Complaint**, **Go to Student Dashboard**, **Submit Another Complaint**, **Cancel**.

### My Complaints (`my_complaints.html`)
Filter chips with counts (All, Pending, In Progress, Needs Confirmation, Resolved, Declined), search with **✕**, **Clear All Filters**, **New Complaint**; per row **View / Edit / Appeal**.

### Case File (`complaint_details.html`) — shared by all roles
Shows the complaint, the teacher's response, decisions, history and deadlines. Always: **Print Case File**, **Back to …**, **Live SLA Tracker**. Action buttons depend on role and status:

* **Student:** **Edit Complaint** (pending), **Withdraw Complaint** (academic only; confirms first), **File 7-Day Appeal to VPAA / President** (asks for grounds). A false-accusation decision shows a note explaining the warning and the appeal deadline.
* **HoD** (or **VPAA** on a complaint naming the HoD — a note says so): **Check Teacher & Send On**, **Refer to Disciplinary Committee**, **Endorse Resolution**, **Escalate to Academic Affairs (VPAA)** (HoD only), **Decline…** (panel with Not upheld / Needs student identity for sealed academic cases / False accusation + facts).
* **Teacher:** **Write Faculty Resolution** (when assigned / in progress).
* **Gender Directorate:** no buttons — "Read-only. The Disciplinary Committee handles this case."
* **Disciplinary Committee:** **Schedule Hearing**, **Return to HoD (academic matter)**, **Decline…** (not upheld only), **Set New Hearing Date** (after a send-back), **Render Finding & Recommend Sanction**, **Record Council Decision**.
* **VPAA:** **Record Final Decision** on academic appeals (refused if the VPAA handled the case itself).
* **President:** **Endorse & Issue Decree** (confirms the final penalty first), **Send Back for a New Hearing** (reason list), **Record Appeal Decision** on a disciplinary appeal, and **Record Final Decision** on an academic appeal against a case the VPAA handled.

### Track Your Complaint (`track_complaint.html`)
Type the reference (spaces, lowercase and O/I/L typos are fine) → **Track Case**. Shows the stage bar, deadline countdown, history with short audit hashes — never the statement, names or private details. **Open My Complaint** → full case (needs sign-in). Unknown references get the same answer every time, so nobody can probe which codes exist.

### Faculty Dashboard (`teacher_dashboard.html`)
Counters, **Assigned Complaints Queue**, **How Responding Works** (side panel; **Close**), **Decisions Concerning You** (final decisions on disciplinary cases about you, "Issued by the President"; submit a 7-day appeal directly after the decision is issued), per case **View / Respond**.

### Respond to Student Complaint (`teacher_respond.html`)
Explanation, optional evidence (e.g. corrected mark sheet), and the finding: *Propose Score Amendment* / *Maintain Original Assessment* / *Keep In Progress*. **Submit Response**, **Cancel**.

### HoD Dashboard (`admin_dashboard.html`)
**Academic Queue**, **All Academic Complaints**, counters, and the action table: **Case File**, **Check & Send**, **Refer to Disciplinary Committee**, **Endorse Resolution**. The Gender Directorate sees this page as a read-only list with **Read** links.

### All Complaints (`admin_all_complaints.html`) — HoD, VPAA, President
Filter tabs (All, Pending, In Progress, Needs Confirmation, Resolved, Escalated, Declined); per row **View**, and action links only for the office that handles that case.

### Check & Send On (`admin_assign.html`)
Three checks (enrolled; named teacher teaches this course — check the timetable, some courses have two; valid academic complaint), **Teacher Concerned**, **Enforce Blind Review**, instructions → **Confirm Assignment**. **Decline…** opens reason (not enough evidence / out of scope / needs student identity on sealed cases) + facts → **Confirm Decline**. **Refer to Disciplinary Committee instead →**. **Cancel**.

### Endorse the Teacher's Fix (`admin_confirm.html`)
Note for the student → **Endorse & Close Case** or **Ask Teacher to Revise**.

### Refer or Escalate (`admin_escalate.html`)
**Send to**: Disciplinary Committee (disciplinary matter) or VPAA (academic deadlock); **Gender-related** tick; justification → **Confirm Escalation to Committee**.

### Course List (`roster.html`) — HoD and System Administrator
Per-semester list of which teacher (by **staff ID**, never by name — names repeat and get misspelled) teaches which course and section. **Download a template**, **Check the File** (validates the Registrar's CSV) → **Replace the Course List** / **Cancel**; **Add Entry**.

### Disciplinary Committee Portal / My Cases (`committee_dashboard.html`)
Committee: counters, **Conduct Cases**, "Who decides what" box; per case **Case File**, **Set Hearing or Decline**, **Recommend Penalty**, **Record Council Decision**. VPAA/President (`?view=executive`): **Handle (names the HoD)** (VPAA), **Decide Appeal**, and **Endorse & Decree** (President).

### Committee Case File (`committee_complaint_details.html`)
Confidential view: details, statement, ruling, history. **Back to Dashboard**.

### Record the Hearing Outcome (`committee_decision.html`)
Hearing date, finding, recommended penalty, facts, "both sides were heard" tick → **Send to the University Council**.

### Record University Council Decision (`council_resolution.html`) — Disciplinary Committee
Meeting date, minute number, kept / increased / decreased, final penalty, reason, **signed minutes upload**, "copied accurately" tick → **Save Council Decision & Send to President**.

### Accounts & Roles (`sysadmin_dashboard.html`)
* **Waiting for Your Approval** → **Approve / Reject** the other administrator's role requests.
* **Start someone's account** → pick the person (the list shows who's already set up) and how to send the code: **SMS to their own phone**, **Their Telegram**, or **Show it here, to hand over in person** → **Send activation code**. It warns before you press if delivery can't work (no phone, no Telegram, or a judging/admin role whose code must go to their own phone).
* **Change a Role or Account Status** → "Make …" (sensitive roles say "needs approval"), Deactivate, Reactivate + reason → **Apply Change**.
* **All Accounts**, **Add an Account** → **Create Account & Send Invitation**, **Current Semester** → **Save Semester**, **Administrative Log**.
* **switch to the other administrator** (demo only) — to try two-person approval alone.

### Other files
* `workflow_visual.html` — visual cheat sheet for the team.
* `index_option_a/b.html`, `preview_option_a/b/` — old design experiments, not the live app.
* `.backup/` — snapshots taken before big changes.

---

## 8. Signing in and accounts

**How it works:**
1. The System Administrator (or the person's HoD) creates the account and issues a **one-time activation code**.
2. The code goes to the person's **own phone (SMS)** or **Telegram**, or is handed over in person.
3. First visit: **"First time here"** → ID + code + choose a password.
4. After that: ID + password.

**Code rules:** stored only as a hash; single use; expires in **7 days**; dies after **5 wrong guesses**; repeated failures pause the account. For judging or administering roles (Committee, VPAA, President, admin) the code can only go to that person's own phone — never shown on the issuer's screen — so whoever issues it can't use it.

**Why codes instead of email links?** Ambo students rarely open their @student.ambo.edu.et mailbox, so an emailed confirmation link would lock most of them out. Phones and Telegram are what they actually check.

**Why not the university portal password?** A student's portal password unlocks their grades, registration and mail. If it entered this system, a breach here would become a breach of everything. Changing it later wouldn't undo that.

**Under the hood:** Supabase Auth stores passwords. The API checks the login token's signature (HS256/ES256/RS256 with key rotation), then reads the person's **role from the database, never from the token** (people can edit their own token metadata). A valid login with no profile behind it is refused (it used to fall back to "student" — fixed). Deactivating an account takes effect at the next token refresh. Sessions refresh themselves shortly before expiring, so a long sitting with a case file doesn't lose a draft.

---

## 9. Notifications

| Channel | Cost | Notes |
| :--- | :--- | :--- |
| **Telegram** (@AmboCMSBot) | Free | The main channel: every step reaches people here, since Ambo students rarely check their university email. |
| **Email** (a dedicated Gmail account) | Free, about 500 a day | Students get email **only for decisions**; staff get every notice addressed to them. Comes from a `@gmail.com` address, so it can land in spam. |
| **SMS** (AfroMessage for live +251 numbers; Africa's Talking sandbox for testing) | Paid per message | Only for urgent notices. The sandbox reaches a simulator, not real phones. |

**Email** is sent through Gmail with an app password (SMTP, written by hand — no library). Why Gmail? The team has no domain of its own, so services like Brevo (kept in the code for when the university gives an address on a domain) can't send from a proper address. Missing mail settings are an error on the live site, never a silent "pretend it was sent". Vercel needs `MAIL_DRIVER=gmail`, `SMTP_USERNAME` and `SMTP_PASSWORD`; `php scripts/send_test_email.php you@example.com` checks the setup. Supabase Auth itself never emails anyone (people sign in with their university ID and activation codes), so its email settings are unused; matching templates for its login emails were drafted in `docs/email-templates/` in case that changes.

**Who is told** (fixed 7 Dec):
* The student who filed, and the teacher concerned on academic cases (once the case is sent to them).
* The HoD of the complaint's **own** department (not just the first HoD in the database), or the VPAA when it names that HoD.
* Every active Committee, VPAA, President or Gender Directorate account where relevant; never a deactivated account, never the person who acted.
* A teacher named in a disciplinary case hears **only the decision and their own appeal**.
* Overdue reminders go to whoever must act next.
* **Students are emailed only for decisions** (resolved or declined). Every other step reaches them on Telegram and in the portal, where they actually look. Whether an action is a "decision" is read from the workflow rules, so new actions are covered automatically.

**What they read:** a message for each of ~20 events and each person, in university words: what happened, what to do next, the deadline (in East Africa Time), the facts behind a decline, and how to appeal. **No student names anywhere.** For disciplinary cases, the subject line, Telegram and SMS say only "update on case …", because they show on lock screens; the teacher's penalty is in the email only.

**A privacy bug that was fixed:** a teacher's response on a sealed complaint used the teacher's redacted copy of the case, so the notice went to the wrong student. The notifier now re-reads the case itself.

---

## 10. Privacy and security

* **Sealed identity.** The server removes the student's name and ID before a teacher ever receives the case (`redactForRole`); it isn't just hidden on screen. Serious cases are sealed automatically. It always looks the same: "🔒 Sealed identity — Verified enrolled student". "Anonymous" and "sealed" are the same feature: the university knows who filed (so false complaints can be traced), the teacher doesn't.
* **Primary Case + Linked Companion Cases:** when different students file matching complaints (same track, department, teacher, and course for academic cases), the HoD/VPAA (academic) or Disciplinary Committee (disciplinary) can link them under one Primary Case (`parent_case_id`) and optionally apply shared workflow actions across linked cases (except false-complaint warnings, which remain individual)—without exposing any complainant's identity or statement to other students or teachers.
* **Who sees what** is decided in one place on the server (`AccessPolicy.php`) and mirrored in the pages. The sysadmin sees no complaints; the Gender Directorate sees only gender-related cases; teachers never see disciplinary cases.
* **Random references** (`AMB-XXXX-XXXX`, ~1.1 trillion possibilities, no I/L/O/U to avoid misreading). They can't be guessed or counted through, which is why the separate tracking PIN was dropped (6 Dec). Old numbered references (`CMP-101`) work only for signed-in people.
* **Public tracker hardening** (6 Dec): removed sample buttons that exposed case numbers and PINs, the share link containing a PIN, and the alert delivery log; no notification records in the public view.
* **Tamper-evident audit trail.** Each history entry contains a hash covering the previous one and the actor's role. That's why old entries are never rewritten, even after roles were renamed — screens just show the new name.
* **Admin log** (`admin_audit_log`) can't be edited or deleted by anyone.
* **Two-person rule** for powerful roles (second sysadmin approval).
* **Database row-level security** (Supabase RLS) and fixes from Supabase's security advisor (migration 008).
* **Deployment leak fixed** (6 Dec): Vercel was serving every file as downloadable, including PHP source and config. Now only the pages, assets and one API entry point are published. (A side effect — `database/` in the ignore list also hid `src/Database/` and broke the API — was found and fixed the same day.)
* **Uploads** go to Supabase storage through short-lived signed links.
* **Planned:** CAPTCHA on sign-in (see section 15).

Relevant law: Ethiopia's Personal Data Protection Proclamation No. 1321/2024.

---

## 11. Design: how it looks and why

**Concept: "The Registrar's Ledger."** A student filing about a grade or harassment is anxious, so the interface should feel like a calm, trustworthy official record: steady, exact, nothing flashy.

* **Colours from the university emblem:** Ambo navy `#0B427A` (the shield) for structure and main buttons; Ambo gold `#F7BE68` (the border) used for **one meaning only — "an authority signed this"** (endorsements, decrees). Warm paper background `#FAF8F3`, white cards, thin lines instead of shadows. Oxblood marks the misconduct track. All status colours pass WCAG AA contrast. (Navy/gold come from Brandfetch's listing for ambou.edu.et and match the emblem; still to be confirmed with the university's communications office before printing.)
* **No purple, no gradients, no glowing or glassy effects** — they read as "AI-generated app" and undermine trust.
* **Typography:** Noto Serif headings (the institution's voice), Inter for everything people read and type, JetBrains Mono for case codes. Their **Ethiopic** versions are included so Amharic and Afaan Oromo text keeps the same look.
* **Mobile first:** designed at 375px; every tap target at least 44px; inputs at least 16px so iPhones don't zoom; tested at 390px phone width, light and dark.
* **Motion only to explain a change**, never decoration.
* **Accessibility:** visible focus outlines, errors announced to screen readers, contrast checked.
* The full rules are in `DESIGN.md`. The team also uses AI design-review skills (anti-"AI slop" checks, accessibility gate, stress tests with long Ethiopian names and Amharic text).

---

## 12. Technical architecture

```
Browser pages (HTML + CSS + app.js)  ──►  /api/...  ──►  api/index.php  ──►  endpoints/*.php
        │  (demo: sample data in browser)                        │
        │                                                        ▼
        └── PWA (manifest.json, sw.js)               src/ (workflow rules, security, notifications)
                                                                 │
                                         Supabase: PostgreSQL + Auth + Storage   Telegram / SMS / Gmail
```

* **Front end:** 20+ HTML pages, `assets/css/style.css` + `nav.css` (one design system), `assets/js/app.js` (shared logic, demo data, session handling). No framework — the team removed an earlier React attempt in October to keep it simple and fast on cheap phones. Offline cache version is bumped whenever pages change so phones get the new version.
* **API:** PHP 8, no Composer/libraries. `ComplaintStateMachine.php` is the single list of every action: which role may do it, from which status, to which status. `ComplaintRepository.php` applies it in the database; `AccessPolicy.php` decides visibility; `AuthMiddleware.php` + `Jwt.php` handle login tokens; `NotificationDispatcher.php`, `NotificationMessages.php`, `NotificationRenderer.php` send alerts; `StudentWarnings.php` / `StudentConduct.php` handle false-complaint warnings; `CouncilResolution.php`; `RosterImporter.php`; `AccountActivation.php`.
* **Why one API file?** Vercel's free (Hobby) plan allows 12 serverless functions and the project had 21 PHP files. So `api/index.php` routes every `/api/...` address to the matching file in `endpoints/`, accepting only plain names so a route can't reach outside that folder. Addresses stayed the same.
* **Database:** Supabase migrations `001`–`012`:
  001 schema · 002 security rules, storage, realtime · 003 disciplinary cases straight to the Committee · 004 Council resolution · 005 rename role/track keys · 006 sysadmin + course lists · 007 Disciplinary Committee + student warnings · 008 security advisor fixes · 009 random references, no PIN · 010 activation codes and login · 011 separate login id from person id · 012 VPAA split from President. All applied to the live Supabase project.
* **Scheduled job:** daily maintenance at 06:00 UTC (deadlines, reminders, warning expiry).
* **Tests:** `php tests/run_tests.php` (~270 checks: workflow rules, access, tokens incl. tampered/expired/forged ones, notifications…). Run before every push.
* **Stored names:** decline types are `not_upheld` and `false_complaint` (the button says "False accusation").
* **Demo vs. real:** with nobody signed in, pages use browser sample data and a demo-role header; on the production site that header is ignored.

---

## 13. History: how the project got here

| When | What happened | Why |
| :--- | :--- | :--- |
| Apr–Jun 2026 | First version: landing pages, navbar, basic roles. | Course project start. |
| Aug–Sep | Repo cleaned up; Vercel routing fixed. | Deployment. |
| Oct 17 | React removed; folder restructured. | Simpler, plain HTML/JS. |
| Oct 19 | **25% milestone**: 4 roles (Student, Teacher, Admin, Committee), 10-table schema, demo data, audit-hash utilities. | Milestone defense. |
| Oct 23–28 | Committee track, mobile fixes (44px, no iOS zoom), anonymous track, landing carousel. | Feature build-out. |
| Nov 3 | A role realignment was tried and reverted. | Didn't fit the real structure. |
| Nov 25 | **6-role, two-track workflow** + sealed identity; PHP API + Supabase + Telegram/SMS/email. | Research showed one track for everything was unsafe. |
| Nov 29 | `DESIGN.md` — "Registrar's Ledger" design system. | Make it look official, not generic. |
| Nov 30 | All role entrances on home page; live tracker. | Easier demos. |
| Dec 2 | **Disciplinary cases skip the HoD** and go straight to the Committee; disciplinary complaints can't be withdrawn. | Safety: the department shouldn't see harassment cases first. |
| Dec 5–6 | **Big workflow rework**: Disciplinary Committee replaces "ASDC" (it covers students too); Committee → Council → President chain; Council recorded by the President's office; send-back with reasons + 48h; complaints naming the HoD go to the VPAA; facts on every decline; false-complaint warnings; sysadmin role; per-semester course lists; renamed confusing internal keys. Page audit removed invented bodies and jargon ("Senate Code", "docket", "dossier"). | Match how Ambo really works; remove conflicts of interest. |
| Dec 6 | Vercel 12-function limit → one API entry; deployment file leak closed. | Free hosting plan; security. |
| Dec 6 | **Random references, no PIN**; plain status words in alerts; copy buttons. | Unguessable, simpler for students. |
| Dec 6 | **Real login with activation codes.** | Students don't read email; never touch portal passwords. |
| Dec 7 | **VPAA separated from the President.** | One account was on both sides of two appeals. |
| Dec 7 | **Email via Gmail; students emailed only for decisions; right people notified; message for each step.** | No domain; students look at Telegram; privacy bug fix. |
| Dec 7 | **One "Decline…" button**; "Endorse Resolution" wording; "Record Panel Result". | Two similar buttons confused HoDs; not every case is about a grade. |

---

## 14. Research and legal basis

The workflow was designed from a research pass (`docs/WORKFLOW_DESIGN_RESEARCH.md`) comparing real universities' procedures, then adapted to Ambo's structure:

* **Ethiopian Higher Education Proclamation No. 1152/2019** — student rights, fair treatment, protection from harassment; penalties follow it and Ambo's rules.
* **Personal Data Protection Proclamation No. 1321/2024** — how identity and case data must be handled.
* Other universities used as precedents: Sheffield, Edinburgh Napier, London Met (anonymous reports and their limits), UCL, University of London, Kent, Sydney (appeal grounds: procedure error, new evidence, bias — not mere disagreement), CUHK (repeat complaints), Western Sydney.

Lessons taken: the accused must never be the gatekeeper; never promise "guaranteed anonymity" (the system says identity is *sealed from the teacher*, not that nobody knows); separate investigation from decision; give reasons; keep one set of rules shared by pages, API and database.

The research also noted that no public Ambo complaint procedure was found, so the rules are the team's proposal and must be approved by the university before real use.

---

## 15. Known gaps, open items and outdated documents

**Still to do / open:**
* **CAPTCHA** on Supabase sign-in — wanted by the team, not added yet.
* **Security gap:** a system administrator can change a privileged account's phone number and then send an activation code to it. The two-person rule covers role changes but not contact-detail changes.
* Brand colours to be confirmed by the university's communications office.
* Deadlines and rules need official university approval before production.
* **Student conduct cases** are handled in the API; a dedicated screen isn't in the pages yet.
* Design clean-up continues: about 350 inline styles remain in pages, and a few pages still carry old purple styling (`DESIGN.md` → "Drift to fix").
* Brevo email is ready for when the team gets a domain.

**Outdated documents — trust this file over them:**
* `README.md` — describes the older 4-role version and MySQL.
* `docs/INSTITUTIONAL_COMPLAINT_POLICY.md` — an early draft with Deans, campuses and a 5-tier ladder that the system no longer uses.
* `docs/MILESTONE_25_REPORT.md` and `docs/AMBO_CMS_25_PERCENT_SUMMARY.md` — the October milestone (4 roles, admin triages everything).
* `AGENTS.md` — still says the project is static pages only; the PHP/Supabase back end now exists.
* `TEAM_WORKFLOW_GUIDE.md` — accurate as of 6 Dec, but before the VPAA/President split.

---

## 16. Glossary

| Term | Meaning |
| :--- | :--- |
| HoD | Head of Department |
| VPAA | Vice President for Academic Affairs |
| DC | Disciplinary Committee (staff and students) |
| ASDC | Old name used for the Disciplinary Committee in earlier code |
| Track | Academic or Disciplinary |
| Triage | The HoD's first check of a complaint |
| Blind review | Student's name hidden on the script being re-checked |
| Sealed identity | Teacher can't see who filed (if an individual mark can't be verified anonymously, HoD may decline as `identity_required` so the student can re-submit unsealed) |
| Not upheld | Declined in good faith, no warning |
| False accusation | Declined because the student knew it was untrue; warning |
| Conduct case | Opened after two confirmed false-complaint warnings |
| Remand / send back | President returns a case for a new hearing |
| Decree | The President's formal decision imposing a penalty |
| SLA | The deadline for a step |
| Course list / roster | Which teacher (by staff ID) teaches which course, per semester |
| Activation code | One-time code to set up an account |
| Audit trail / hash chain | History where each entry locks in the one before |
| PWA | Website installable like a phone app |
| Supabase | Hosted PostgreSQL database, logins and file storage |
| Vercel | Hosting service running the site and API |

---

## 17. FAQ — the "why" questions

* **Why must students log in if they can hide their identity?** So only real enrolled students file, and false accusations can be traced. Sealing hides them from the teacher only.
* **Why can't I withdraw a harassment complaint?** Misconduct affects other students too; once reported, the university must see it through.
* **Why doesn't the teacher see disciplinary cases?** To protect the student and witnesses from pressure. The teacher is told the final decision and can appeal.
* **Why does a complaint about the HoD go to the VPAA?** Nobody judges a complaint about themselves.
* **Why are the VPAA and President separate accounts?** With one shared account, the same person could decide a case and then hear the appeal against it.
* **Why can't the system administrator read complaints?** IT staff manage accounts, not cases; it protects privacy.
* **Why does giving someone a Committee/VPAA/President/admin role need two administrators?** One rogue admin shouldn't be able to make themselves (or a friend) a judge.
* **Why no Council login?** The Council decides by signed minutes; the Disciplinary Committee records them with the minutes attached and forwards the case to the President.
* **Why is there one "Decline…" button?** Two look-alike buttons confused people; the panel makes the choice explicit, and "false accusation" stays locked until proof is attached.
* **Why does every decline need written facts?** So the student understands and can appeal properly.
* **Why do false complaints give a warning, not an instant penalty?** One mistake shouldn't punish an honest student; it takes two confirmed warnings within a year, and each can be appealed.
* **Why random codes like AMB-7K3Q-X9PD?** They can't be guessed, so the code alone is safe for tracking without a PIN.
* **Why Telegram and SMS instead of email?** Ambo students rarely check their university email.
* **Why are students emailed only for decisions?** Fewer, important emails; everyday updates go to Telegram and the portal.
* **Why activation codes instead of the university portal password?** So a breach here can never expose students' grades, registration or mail.
* **Why does the gold colour appear so rarely?** Gold means "an authority signed this" — it marks endorsements and decrees only.
* **Why plain HTML/PHP instead of React or Laravel?** Simple, fast on low-end phones, cheap to host, and easy for the whole team to read.
* **Why one PHP file under `api/`?** Vercel's free plan allows only 12 functions; one router file serves them all.
* **Why is "False accusation" greyed out?** It needs proof attached by staff first (for example the original exam paper). Ask the teacher to attach it to their response.
* **Why didn't I get an email when I filed?** Students get email only for decisions; every other step comes on Telegram and shows in the portal. Check spam if a decision email is missing.
* **Can I try it?** Yes: open the sign-in page and click any demo role button.
