# Privacy of the AI features

This page is for the person at your organisation who answers the question "what happens to our people's data when the AI features are on?" It says what leaves the LMS, what stays, who can see it, and for how long, and it gives you text to adapt for a privacy notice and a list to go through before you sign an agreement with an AI company. **It is not legal advice**: have your data protection officer or lawyer read it, because what you must do depends on where you and your learners are.

## In plain words

- The AI features work by sending text to an **AI company** that you choose (OpenAI, Anthropic, Google, Microsoft Azure, or any service you name). With a model **you run yourself** (Ollama, LM Studio and others, see "Local models" in `AI.md`) nothing leaves your own servers.
- What is sent is **text needed for the answer** (a question, some lesson text, a short conversation), never a name, an e-mail address, a user number or a password of a person. The AI company still receives whatever a person types in a question.
- **Nothing is sent until someone uses a feature.** Switching the AI off on the Knowledge AI Assistant's Settings tab (`knowledgeassistant_ai_enabled`) stops everything at once.
- What the LMS itself keeps, and for how long, is listed below. Each item can be switched off or deleted.

## What is sent to the AI company, feature by feature

| Feature | What is sent | What is never sent |
| --- | --- | --- |
| **Course help** (learners, in the Knowledge AI Assistant's chat) | the learner's question; extracts of the lessons of that course that the question needs (up to about 12,000 characters); the last six exchanges of that learner's conversation in that course, if the conversation is kept | the learner's name, e-mail, user number or group; other learners' questions; test and quiz questions of the course (they are never read) |
| **Course Creator** (course authors) | what the author types (the brief, the audience, pasted text); lesson text of the course for drafts of questions, outlines and FAQs; the questions learners asked that the course could not answer (only if the platform keeps them, cleaned, see below); for a picture: only the words the author wrote for it and the lesson title | the author's name; the lesson text for a picture; anything about learners except the cleaned questions of an FAQ draft |
| **Admin Insights** (administrators) | the question the administrator typed | any report, any learner or course data, the list of courses: the report is chosen by the AI and run inside the LMS |
| **Knowledge Assistant** | the question, the recent conversation, extracts of the knowledge items of your organisation (see that plugin's README: it is a separate plugin) | |

**At-risk reminders** (only when an approver presses "Improve wording with AI"): the course name, its due date, the progress and the drafted text, with a placeholder instead of the learner's name. The LMS keeps the list of suggested, sent and skipped reminders.

## What the LMS keeps about them

| What | Where | Who can see it | For how long | How to stop or delete it |
| --- | --- | --- | --- | --- |
| **Tokens used** (a count of how much each feature used, per site, per day) | `aicore_usage` | the platform's super administrator, on the AI usage screen | forever (counts only: no text, no user) | not personal data |
| **A learner's chats in a course** (what they asked and were answered, kept so that a follow-up is understood) | `knowledge_chat_conversations` (with `course_id`) and `knowledge_chat_messages`: the stored text is what the learner wrote and the answer; the title has e-mail addresses, web addresses, telephone numbers and long numbers taken out. What is sent to the AI has them taken out too | the learner only: the administration's chat list, dashboard and reports leave course chats out | `knowledgeassistant_course_memory_days` days (30 by default; 0 keeps nothing) | the learner archives a chat (it then no longer counts toward the limit); **on the web a learner cannot delete a chat for good** (an administrator can, on request; the mobile app can); the scheduled cleanup deletes by age |
| **Questions the course help could not answer** (cleaned, **without who asked**) | `aicore_unanswered` | the administrators who can use that course (Course Creator) | **off by default**; when on, `knowledgeassistant_unanswered_days` days | set the days to 0 on the Usage and limits tab: what was kept is deleted when you save |
| **How the course help was used** (the course, the mode, how many pieces: **no question, no answer**) | `knowledge_course_events`, with the user's number | the database only | until you clear it | not text |
| **Drafts of the Course Creator** (text the author wrote or the AI drafted, source material only until the course is made) | `coursecreator_drafts`, with the author's number | the author | until the draft is discarded or used | discard the draft |
| **Pictures of a draft** | `files/appLms/coursecreator/<draft>/` | the author, through the plugin | until the course is made or the draft is discarded | discard the draft |
| **The audit log** | the LMS's activity log | administrators who can read it | as your LMS keeps it | **what was done and when, never the words** (see `AUDIT.md`) |

## Where the data goes

Every AI company you use receives the text above, under its own terms. Before you switch a feature on, go through this list with each one (look at the company's **current** terms, not this page):

1. **Is what we send used to train their models?** Many companies say no for business API use by default and yes for their consumer products; check, and ask for it in writing.
2. **How long do they keep requests, and why** (for example to detect abuse)? Can that be shortened?
3. **Where is the data processed and stored** (which country or region)? Does that fit your customers' rules? Some providers offer a region (for example Azure OpenAI in a European region); a local model keeps everything in-house.
4. **Do they sign a data processing agreement (DPA)** that names them as your processor, with the standard contract clauses where data crosses borders? **Sign it before the first use.**
5. **Who are their sub-processors**, and will you be told when they change?
6. **Security**: certifications, encryption, how a breach is reported to you and in how many hours.
7. **Can you delete your data** and get a confirmation?

The AI engine sends nothing to any address you did not set: the provider's address is fixed per provider, an address you type for a local model or a compatible service is checked first (and private addresses are refused unless the platform allows them), and a key is only ever sent to the provider it belongs to.

## A notice for learners (adapt it)

> **What Tari knows about you.** Tari reads only your own courses, deadlines, progress, certificates and finished test results (title, score, passed or not) to answer you. It never reads or shows test questions or answers to you, and does not help with tests. When an AI service words the answer, those facts and your question are sent to it, without your name or e-mail address.

> **How the course help uses what you type.** When you ask the course help a question, the question, the parts of this course needed to answer it and your last few questions in this course are sent to **[name of the AI company]** to write the answer. Your name and e-mail address are not sent. Please do not type personal details (yours or anyone else's). We keep your conversation for **[30] days** so that you can ask follow-up questions; only you can see it, and **New conversation** deletes it. We do not use it to assess you, and the course help never answers questions of tests. **[Optional: When the course help cannot answer, the question may be kept without your name, so that the course author can write an answer.]** Questions: **[contact]**.

The platform can show a link to your privacy page next to the course help (Knowledge AI Assistant setting `knowledgeassistant_privacy_url`, an `http` or `https` address); the mobile app is given it as `privacy_url`.

## A text for your customers (adapt it)

> **AI features.** The platform can use AI services provided by **[AI company, with its address and country]** to help learners (answers about their course), authors (drafts of questions, outlines, FAQs and pictures) and administrators (finding the right report). Only the text needed is sent, never names, e-mail addresses or user numbers; **[AI company]** processes it as our processor under a data processing agreement and does not use it to train its models. Learners' conversations are kept for **[30]** days, are visible only to the learner and can be deleted at any time. The audit log records what was done, never the words. The features can be switched off for the whole platform or for a tenant at any time.

## Requests from people about their data

| A person asks | Where it is | What to do |
| --- | --- | --- |
| "What do you hold about my questions to the course help?" | `knowledge_chat_conversations` (where `course_id` is set) and `knowledge_chat_messages` for their conversations, and `knowledge_course_events` (counts only) | export the rows of that user; they can also read their conversation in the panel |
| "Delete it" | the same | they use **New conversation** in each course, or delete the rows of that user |
| "Did you keep a question I could not get an answer to?" | `aicore_unanswered` | it has **no user** in it: it cannot be tied to a person, only found by its words if the person tells you what they asked |
| "What drafts did I write?" | `coursecreator_drafts`, `files/appLms/coursecreator` | for authors: delete the drafts |

## Before you switch a feature on

- [ ] A data processing agreement is signed with the AI company, and the answers to the list above are written down.
- [ ] The privacy notice of the platform names the AI company and the purposes, and the page address is set in `knowledgeassistant_privacy_url`.
- [ ] You chose the number of days for the learners' conversations (`knowledgeassistant_course_memory_days`) and whether unanswered questions are kept (`knowledgeassistant_unanswered_days`; off by default).
- [ ] You decided who may use the Course Creator and Admin Insights (their permissions), and told them not to paste personal data of learners into the AI.
- [ ] If a customer's rules forbid sending data outside a region, you use a provider in that region or a local model.
- [ ] Your data protection officer decided whether an impact assessment is needed.
