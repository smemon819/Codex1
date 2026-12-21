# AI Engineering Roadmap (Personal Track)

Based on the "AI Engineering Pakistan" group plan, then changed to fit:
- 30–60 minutes a day (three jobs)
- Existing skills: PHP/WordPress, accounting, Islamic studies
- Goal: build and sell AI tools to Islamic institutions and Muslim businesses in North America

Updated: 21 Dec 2026

---

## 1. The Big Change From the Group Plan

**Group order:** Python → Git → Math → Data → ML → Deep Learning → LLMs/RAG → Apps → Deployment → Products

**My order:** Python → Git + SQL + Pandas → LLM apps → RAG → Agents → Deployment → first paid pilot. ML, Deep Learning and Math come in **Year 2**, in light doses only.

| Factor | A: Follow the group order | B: This track (recommended) |
|---|---|---|
| Time to first sellable tool | 12–18 months | 8–10 months |
| Cost | Free | About $5–10/month for API usage [ASSUMPTION]. Free local models also work. |
| Difficulty | High early (math, ML theory) | Gradual. You build real things early. |
| Long-term value | Deep foundations | Income first, then deep foundations in Year 2 |
| Halal | Same | Same |
| Scalability | Good for a job as an ML engineer | Good for a services and product business |
| Community fit | 100% in sync with the group | In sync until 14 Feb 2027, then partly separate |

**Why B:** Most paid AI work for madrasas, masjids and small businesses is LLM application work: chatbots, document Q&A, automation. It is not training models. ML theory still matters, so it stays in the plan, just later.

**Trade-off:** After February you will be ahead of or beside the group, not inside its daily lessons. Stay in the Discord anyway for questions and accountability.

---

## 2. Weekly Rhythm (about 5 hours a week)

| Day | Time | What |
|---|---|---|
| Mon–Fri | 45 min | 35 min coding, 10 min reading or video |
| Saturday | 60–90 min | Weekly project |
| Sunday | Off | Optional 15 min review of the week's code |

Rules:
1. Code first, video second. Never watch more than you type.
2. Push code to GitHub every day you code. The streak counts, not the size.
3. Write it yourself first. Ask AI to **review** it, not to write it.
4. One resource per topic. Don't switch courses in the middle.
5. Each phase ends with a "gate" test. Don't move on until you pass it.

---

## 3. Phases and Dates

### Phase 0 — Catch Up on Week 1 (21–27 Dec 2026)
- Do group Days 1–6. Skip the theory in Day 1, Parts 1–6.
- Do Parts 10–12 of every lesson (mini project, homework, self-check).
- Project: `student_result_system.py` (no loops or functions).
- Also: create a GitHub account and a `python-journey` repo. Push Day 1–6 files.
- **Gate:** You build the Day 6 project with no copying.

### Phase 1 — Python Foundation (28 Dec 2026 – 14 Feb 2027) — with the group
- Follow the group's weekly lessons on Discord.
- Backup resource: **Python for Everybody** (Dr. Chuck). Free book, videos and exercises.
- In week 3, add Git basics: `git add`, `commit`, `push`, branches. You already know version control ideas from WordPress work.
- Your own mini projects (use group concepts, apply them to your life):
  1. Zakat calculator: gold, silver and cash, with nisab check (only conditionals and math)
  2. Hifz revision tracker: lists and dictionaries; which juz to revise today
  3. CSV cleaner: read a BigCommerce export and find products with empty meta descriptions
  4. Invoice/expense summarizer: read a CSV and print totals by category
- **Gate:** You can write functions, loops, lists, dicts and file reading/writing, and handle errors with `try/except`, without help.

### Phase 2 — Data Skills: SQL + Pandas (15 Feb – 15 Apr 2027)
SQL is your accounting edge. The group's Day 1 roadmap left it out, so add it.
- SQL: SELECT, WHERE, GROUP BY, JOIN. Practice on SQLite (built into Python).
- Pandas: read CSV/Excel, filter, group, merge, export.
- Resources: Zafar Iqbal "AI Engineer Module 2" (NumPy + Pandas, Urdu), and Kaggle Learn "Pandas" and "Intro to SQL" (free, short) [ASSUMPTION: still free, as it has been for years].
- Project: **TaxJar vs BigCommerce reconciliation script.** It flags mismatched orders by state and month. This one project saves you real hours every quarter.
- **Gate:** You can answer a business question from two CSV files using Pandas, and again using SQL.

### Phase 3 — LLM Apps: APIs and Prompting (16 Apr – 31 May 2027)
- How to call an LLM API from Python, set parameters, and get structured JSON output.
- Resources:
  - Anthropic Courses on GitHub: API fundamentals → Prompt engineering → Real-world prompting → Prompt evaluations → Tool use
  - Microsoft "Generative AI for Beginners", 21 lessons, **Urdu translation available**
  - AI Engineering from Scratch, Phase 11, lessons 01–03 (prompting, few-shot, structured outputs)
- Project: **Bulk SEO helper for islamicbookcenter.org.** Read the product CSV, generate draft meta descriptions, and flag likely transliteration errors. Output a new CSV for review. It never edits the store directly.
- **Gate:** A script processes 100 products from CSV, has a cost estimate, and produces output you trust after a spot check.

### Phase 4 — RAG: Chat With Your Own Documents (Jun – Jul 2027)
- Embeddings, vector search, chunking, citations.
- Resources:
  - AI Engineering from Scratch, Phase 11, lessons 04–07 (embeddings, context engineering, RAG, advanced RAG)
  - Hugging Face LLM Course, early chapters, for the concepts
- Project: **Admissions and FAQ assistant for madania.org.** It answers only from the institution's own pages and PDFs, shows the source for every answer, and says "please contact the office" when it is unsure.
- Islamic content rule: do not build an AI that gives fatwas. For religious content, use retrieval with clear sources plus review by a qualified scholar.
- **Gate:** The bot answers 20 test questions. Each answer is correct with a source, or it correctly refuses.

### Phase 5 — Agents, Tools and MCP (Aug – Sep 2027)
- An agent is a loop: think → call a tool → read the result → repeat.
- Resources:
  - Microsoft "AI Agents for Beginners" (Urdu translation available)
  - Hugging Face Agents Course (free)
  - AI Engineering from Scratch, Phase 14: lessons 01 (agent loop), 06 (tool use), 12 (Anthropic workflow patterns), 26 (failure modes), 27 (prompt injection)
  - AI Engineering from Scratch, MCP path (~23 hours, according to the repo)
- Project: **Office assistant agent.** It reads new admission form entries, drafts a reply email, and logs the entry in a sheet. A human approves before anything is sent.
- **Gate:** The agent completes the task 9 times out of 10 and never sends without approval.

### Phase 6 — Deployment: Make It Usable by Others (Oct – Nov 2027)
- FastAPI (a small Python web API), environment variables for keys, Docker basics, cheap hosting.
- **Your unique edge:** connect the Python AI backend to **WordPress** through a small plugin or shortcode that calls your API. Few AI learners can do this. You already can.
- Resources: AI Engineering from Scratch, Phase 0 lesson 07 (Docker for AI), Phase 17 lessons 25 (secrets and audit logs) and 29 (demo interfaces).
- Project: put the Phase 4 FAQ bot live on a staging site as a chat widget.
- **Gate:** A non-technical person uses it with no help from you.

### Phase 7 — First Paid Pilot (Dec 2027)
- Offer one institution a 3-month pilot: FAQ bot or document assistant.
- Price it as setup plus a monthly maintenance fee, which gives recurring income.
- Measure: questions answered, staff hours saved.

### Year 2 (2028) — Foundations, Done Properly
Now the theory makes sense, because you have seen where it matters.
- ML basics: Microsoft "ML for Beginners" (12 weeks, 26 lessons, Urdu available)
- Math only as needed: AI Engineering from Scratch, Phase 1 (math through code)
- Deep learning: Andrej Karpathy "Neural Networks: Zero to Hero" (build a small GPT yourself)
- Rejoin the group's ML/DL stages if their timing matches.

---

## 4. Link Review (from the WhatsApp group)

### Kept

| Resource | Use it for | Note |
|---|---|---|
| Zafar Iqbal YouTube channel — https://www.youtube.com/@zafariqbal_it_trainer | Urdu explanations when stuck | Recommended by several members. I could not open YouTube from my side, so content not verified. |
| Zafar Iqbal AI Engineer Module 1 (Python to OOP) — https://youtube.com/playlist?list=PL0PCSAR_cA6OG3l75Tjww8d8zYbGXJtXi | Phase 1 backup | Not verified (same reason) |
| Zafar Iqbal AI Engineer Module 2 (NumPy, Pandas) — https://youtube.com/playlist?list=PL0PCSAR_cA6O2C8JRTMRC6Up6PkggYweh | Phase 2 | Not verified (same reason) |
| DigiSkills playlist (admin's pick for total beginners) — https://youtube.com/playlist?list=PLRAe1kQKvHx8 | Only if Python feels too hard | Not verified |
| Virtual University course — https://youtube.com/playlist?list=PLKyB9RYzaFRjOqvWr3P2eGYl_4McYvGOj | Slower, academic style | Not verified |
| AI Engineering from Scratch — https://github.com/rohitg00/ai-engineering-from-scratch and https://aiengineeringfromscratch.com | Phases 3–6 and Year 2 | **Verified.** MIT license, 542 lessons in 20 phases, free PDF/EPUB books. Too big to do fully. Use only the lessons named above. |
| Python for Everybody — https://www.py4e.com | Phase 1 backup | Verified. Free and official. Recommended in the group. |
| OneCompiler — https://onecompiler.com | Coding on mobile during breaks | Fine for small tests only |

### Added From My Research (all free)

| Resource | Phase |
|---|---|
| Anthropic Courses — https://github.com/anthropics/courses | 3 |
| Microsoft Generative AI for Beginners — https://github.com/microsoft/generative-ai-for-beginners (Urdu) | 3 |
| Hugging Face LLM Course — https://huggingface.co/learn/llm-course | 4 |
| Microsoft AI Agents for Beginners — https://github.com/microsoft/ai-agents-for-beginners (Urdu) | 5 |
| Hugging Face Agents Course — https://huggingface.co/learn/agents-course | 5 |
| Microsoft ML for Beginners — https://github.com/microsoft/ML-For-Beginners (Urdu) | Year 2 |
| Karpathy Neural Networks: Zero to Hero — https://github.com/karpathy/nn-zero-to-hero | Year 2 |
| Kaggle Learn — https://www.kaggle.com/learn | 2 |

### Dropped

| Link | Why |
|---|---|
| 6 Google Drive folders shared by "Billionaire_Eng" | **Halal flag.** I checked their titles: "Apna College Delta batch" (a paid course), "PDS Web Development Lectures", "ASP.NET Core + Angular Recordings", "Asp.Net Core Training", plus one folder I could not open. These look like recordings of paid courses shared without permission. Many Deobandi scholars (for example, Mufti Taqi Usmani, in his discussion of selling intangible rights in *Buhuth fi Qadaya Fiqhiyya Mu'asira*) treat copyright as a recognized right, so using pirated material is not permissible. Also, none of it is AI. Confirm with a qualified mufti if unsure. |
| aiinstituteofpakistan.com | Could not verify what it offers. Not needed. |
| Single youtu.be links (6 videos) | Could not see their titles. There are no clear reasons to add them. |
| Paid local courses (~1 lakh PKR) | Everything in this roadmap is free and better sourced |

---

## 5. Risks

- **Falling behind:** At 5 hours a week, skipping 2 weeks breaks the chain. If you miss days, do the Saturday project only. Never skip the project.
- **Tutorial trap:** Watching feels like learning. The gates are there to test real skill.
- **Fast-changing tools:** Frameworks change every few months. Learn the concepts (agent loop, RAG, tool use), and the tools become easy to swap.
- **Client data:** Madrasa student data is sensitive. Never send personal data to an AI API without the institution's consent and a clear privacy note.
- **Religious content:** AI can make mistakes in Quran, hadith and fiqh. Always use retrieval with sources and scholar review. Never let it produce rulings.

---

## 6. Next Action

Tonight: install Python and VS Code, then finish Day 1's **Personal Profile Generator**. Push it to GitHub as your first commit.
