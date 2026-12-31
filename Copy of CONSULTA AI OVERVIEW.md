 **CONSULTA.AI: An Intelligent Student–Faculty Consultation, Advising, and Case Management System**.

We would like to share our project's vision, scope, current development situation, and the specific assistance we're looking for.

### **1\. Project Overview and Vision**

CONSULTA.AI is a proposed web-based student–faculty consultation, academic advising, and case management system. It is an academic capstone prototype that uses the **University of Cebu Lapu-Lapu and Mandaue (UCLM) as the study environment and institutional workflow context**, not as a confirmed university-wide deployment.

Our vision is to provide a centralized platform where students can submit consultation requests, faculty can manage appointments and concerns, and authorized personnel can document, monitor, and handle cases requiring additional intervention.

The system integrates AI to assist with concern classification, sentiment and emotion analysis, priority detection, consultation summaries, and follow-up recommendations.

However, **AI is only a decision-support tool. It does not replace human judgment or automatically finalize consultation decisions.**

### **2\. Project Scope and Core Functionalities**

### Based on our approved Capstone 1 manuscript, the proposed system covers the following:

**1\. User Management and Role-Based Access**

- Authentication, email verification, user management, and dedicated functions for Students, Faculty, Dean, Guidance/Student Affairs Office (SAO), and Administrators.

**2\. Student–Faculty Consultation Management**

- Students can submit consultation requests and academic concerns, while Faculty can review, manage, document, and track consultations.

**3\. Smart Consultation Scheduling**

- Faculty availability management, appointment booking, schedule-conflict prevention, rescheduling, cancellations, and consultation tracking.

**4\. OCR-Based Teaching-Load Extraction**

- Integration of Optical Character Recognition (OCR), using TrOCR as the proposed pretrained approach, to extract teaching-load or schedule information from uploaded documents.

The extracted information supports faculty scheduling and availability management. OCR output should be reviewable and correctable rather than automatically assumed to be accurate.

**5\. AI-Assisted Concern Classification**

- Natural language processing to identify and categorize student-submitted concerns and assist Faculty in understanding the nature of each request.

**6\. AI Sentiment and Emotion Analysis**

- Analysis of textual sentiment and expressed emotions to support the identification of concerns requiring additional human attention.

The system must not treat sentiment or emotion predictions as clinical diagnoses.

**7\. AI Priority Detection**

- AI-assisted assessment of academic concerns to recommend appropriate priority levels based on defined indicators such as academic impact, seriousness, recurrence, and time sensitivity.

The system also needs an appropriate method for identifying potentially urgent or high-risk concerns, while keeping academic priority assessment separate from welfare or safety escalation.

**8\. Human-in-the-Loop Validation**

- Faculty must be able to review, accept, modify, or override AI recommendations. AI predictions must not automatically become final decisions, formal referrals, or approved case outcomes.

**9\. Consultation Documentation and Case Management**

- Consultation histories, session notes, student concerns, interventions, progress monitoring, case statuses, and follow-up records.

**10\. Speech-to-Text and AI-Generated Summaries**

- Speech-to-text transcription using Whisper as the proposed approach, with AI-assisted consultation summaries and follow-up recommendations that are reviewed by authorized personnel.

**11\. Case Referrals and Escalation**

- Authorized case referral to the Dean, Guidance Office, or Student Affairs Office, with confidentiality, controlled access, appropriate consent, and documented actions.

**12\. Reports, Analytics, and Administration**

- Consultation statistics, case monitoring, concern trends, reporting, user administration, role permissions, and audit records.

###      **3\. Main System Workflow**

The main participants in ordinary AI-assisted consultation are **Student and Faculty**, with Faculty serving as the primary human reviewer of AI recommendations.

Our intended ordinary workflow is:

**Student submits a concern → Faculty reviews the concern and AI recommendations → Faculty validates the recommendations → Consultation and documentation → Resolution or authorized referral when appropriate.**

Dean, Guidance, and SAO serve specialized functions, including applicable authorized assistance and case-handling pathways.

### **4\. Our Current Development Situation**

We already have an existing Laravel/MySQL codebase, and several system functionalities have been developed.

However, much of our previous AI development, particularly **AI priority detection**, was handled through Codex, an AI coding assistant.

While the previous implementation produced code, model outputs, testing reports, and preliminary accuracy results, the development became divided into numerous phases, revisions, conversations, and technical audits.

Because of this, our group has been struggling to trace and fully understand the complete AI development process.

We also encountered several concerns:

* The AI development methodology and priority-classification criteria were not sufficiently organized and explained to our group from the beginning.  
* We had difficulty tracing why certain pretrained models and approaches were chosen.  
* The initial AI evaluation did not yet have a fully independent, expert-validated reference dataset.  
* Some reported performance metrics showed weaker results for particular priority classes.  
* Additional AI requirements, particularly emotion classification and multilingual validation, still needed further work.  
* Although technical integration tests were conducted, those tests alone could not establish the AI's accuracy or reliability.

For context, our earlier academic priority detection reported **91.11% accuracy**, but its Macro-F1 was approximately **89.69%**, balanced accuracy was **89.50%**, and Moderate-class recall was **76.19%**. The evaluation used team-generated reference examples, so we do not want to present those results as fully independent expert validation.

Our concern is not simply whether the AI can produce predictions. **We need to understand how it works, establish legitimate evidence for its performance, and confidently justify it during our capstone defense.**

### **5\. Why We Are Considering Restarting AI Development**

Because of these difficulties, we are considering **restarting the AI priority detection development from the planning and methodology stage**, as though we were designing that specific AI feature again.

This does not necessarily mean rebuilding the entire web application or deleting all existing work.

We would like to preserve a backup of our current implementation, assess which components can still be reused, and establish a fresh, organized development approach for the AI functionalities.

Before implementation, we want to clearly define:

1. What the AI is supposed to accomplish according to our approved manuscript.  
2. How student concerns will be processed from input to AI recommendation.  
3. How the academic priority levels and classification criteria will be established and supported by legitimate references.  
4. Which pretrained AI models are suitable and why they should be selected.  
5. How evaluation datasets and reference labels will be prepared and independently validated.  
6. What evaluation methodology and performance acceptance criteria will be used.  
7. How AI outputs will be integrated with mandatory Faculty review.  
8. How the entire process and results will be documented for our defense.

We prefer **using suitable pretrained AI models instead of training models from scratch**.

### **6\. Expected AI Performance and Validation**

One of our major requirements is proper AI evaluation and justification.

We would like to target **90% or higher performance where appropriate and academically justified**, supported by actual independent validation rather than simply claiming that the target was achieved.

The evaluation should include:

* Accuracy, precision, recall, and F1-score.  
* Macro-F1 and balanced accuracy where applicable.  
* Per-class performance and confusion matrices.  
* Appropriate testing across English, Filipino, Cebuano, and Taglish.  
* Qualified human validators and independently established reference labels.  
* Clear documentation of dataset preparation, evaluation procedures, model limitations, and errors.  
* Justification for the chosen pretrained models and their suitability for the capstone's AI tasks.

We understand that achieving 90% cannot be guaranteed. We want a proper methodology and a clear plan for evaluating alternatives if a particular approach does not meet the approved criteria.

### **7\. What We Expect From the Developer**

We are looking for assistance not only with coding and integration, but also with organizing the AI development process so our group can follow and understand it.

We would appreciate:

* An initial assessment of our existing codebase and completed functionalities.  
* A structured development roadmap aligned with the approved manuscript.  
* A clearly explained AI architecture and priority-detection methodology.  
* Proper model-selection rationale and evaluation procedures.  
* Defined deliverables and acceptance criteria before implementation.  
* Working demonstrations of the core functionalities.  
* Testing evidence, source-code documentation, and technical walkthroughs.  
* Knowledge transfer so our group can explain the system during our defense.

We want to avoid repeating our previous experience where substantial implementation progress occurred but our group struggled to understand and validate the development decisions.

