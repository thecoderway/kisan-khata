# Simplified Stock Management & Inventory Reports UX Blueprint

**Status:** Proposed UX specification for review; documentation only  
**Base:** `main`  
**Scope:** Stock Management and Inventory Reports  
**Existing foundation:** `docs/inventory/07-inventory-ux-blueprint.md`  
**Change type:** Documentation only. No application code, API, data, or business logic changed.

---

## 1. Product goal

Make stock management understandable to a small-shop owner or staff member who is not comfortable with technical software. The user should be able to complete routine stock tasks without learning inventory terminology or navigating a large collection of tabs and action buttons.

The experience must be:
- **Task-first:** show what the shopkeeper wants to do, not internal module names.
- **Progressively disclosed:** show the common next step first; place less-used details in a clearly named secondary area.
- **Safe:** never silently post, adjust, delete, or otherwise change stock.
- **Consistent:** use the existing Tabler theme, layout, controls, drawers, and established application patterns.
- **Responsive:** mobile-first, while also reducing desktop clutter and duplicate presentation.
- **Complete:** simplify access without removing any existing capability, register, report, permission, or audit history.

Primary principle:

> दुकानदार को यह नहीं सोचना चाहिए कि कौन-सा विकल्प चुनना है। उसे अपना काम बताना चाहिए और Kisan Khata उसे सही जगह पहुँचाए।

## 2. Current baseline

### 2.1 Stock Management

Route: `/inventory/stock`

The current six navigation groups contain these existing capabilities:

| Current group | Existing capabilities |
|---|---|
| स्टॉक की स्थिति | Alerts, available stock, batches |
| माल की आवक | Purchase, opening stock |
| वापसी और खराब माल | Supplier returns, damage/expiry write-offs |
| स्टॉक में सुधार | Adjustments, reconciliation |
| स्टॉक का हिसाब | Immutable stock movement history |
| सप्लायर और सेटिंग | Supplier directory, inventory settings |

### 2.2 Inventory Reports

Route: `/inventory/reports`

The current four groups contain ten read-only reports:

| Current group | Existing reports |
|---|---|
| माल की स्थिति | Product/stock, batch stock |
| ध्यान देने वाला माल | Low stock, expiry |
| माल का लेन-देन | Purchases, stock movements |
| वापसी और सुधार | Customer returns, supplier returns, adjustments, damage/expiry |

### 2.3 Existing duplication

Some operational views overlap with read-only reports: low-stock alerts, expiry, available stock, batch stock, purchase register, movement history, supplier returns, adjustments, and damage/expiry.

This overlap is intentional because an operational workflow and a read-only report serve different purposes. The redesign must reduce repeated full lists and navigation clutter without removing either capability.

---

## 3. Non-negotiable technical and business boundaries

This initiative is a presentation and interaction redesign only.

- Keep routes, API contracts, controllers, services, models, database schema, calculations, and persisted records unchanged.
- Do not change stock ledger semantics, FEFO, batch allocation, expiry rules, stock balance calculations, purchase posting, opening-stock rules, adjustment posting, write-off posting, supplier-return eligibility, customer-return behavior, permissions, tenant isolation, or audit history.
- Keep reconciliation distinct from adjustment. Reconciliation identifies a difference; it must not silently change stock.
- A draft or saved-but-unposted document must not change available stock.
- Posting must continue to follow the existing authorization and workflow.
- Supplier return must continue to use only an eligible posted purchase batch under existing rules. Inactive suppliers must remain unavailable where current rules require this.
- Customer return entry remains in its existing sales/customer-return workflow. Its inventory report remains read-only.
- Reports remain read-only. No edit, delete, or post action may be introduced in a report.
- Do not invent totals, status counts, summaries, filters, or data fields. Show a metric only if the existing response supplies the correct value and its meaning is unambiguous.
- Do not add filters unless the current report endpoint supports them.
- Never aggregate quantities across unlike units (for example, kilograms and litres).
- Preserve Staff, Manager, and Owner authorization behavior exactly.
- Keep existing Tabler theme, layouts, components, drawers, and application conventions. No new design system.
- If a desired improvement requires backend/API/business-rule changes, stop and request explicit approval.

## 4. Proposed Stock Management information architecture

Replace six peer-level navigation groups with **four primary shopkeeper tasks** and a small **अन्य काम** secondary area.

### 4.1 Main landing page

Page title: **स्टॉक प्रबंधन**  
Introductory helper: **अपनी दुकान के माल का हिसाब रखें।**

Four primary tasks, in this order:

1. **माल देखें** — available stock, low-stock attention, expiry attention, and batch details.
2. **माल दर्ज करें** — new purchase and opening stock.
3. **वापसी या खराब माल** — supplier return and damage/expiry.
4. **स्टॉक मिलाएँ** — reconciliation and, separately, authorized adjustment.

Secondary area, labelled **अन्य काम**:
- स्टॉक का पुराना हिसाब
- सप्लायर
- स्टॉक सेटिंग (only for roles currently authorized)

Do not display all inner sections as peer-level buttons on the landing page. Each primary task opens a focused workspace with its own title, short explanation, and relevant actions.

### 4.2 Task A — माल देखें

This is the default Stock Management landing destination.

Purpose: answer “अभी कितना माल बचा है और किस पर ध्यान देना है?”

Content hierarchy:
1. Available stock/product list as the primary content.
2. Concise attention summaries for low stock and expiry, only when supported by existing data.
3. Clear links/actions to open the full low-stock or expiry list.
4. Product-level batch details as an expandable detail, not a second full register shown beside the stock list.
5. Link to the corresponding full read-only report where useful.

Do not create a new combined stock/alert API. Use current data sources and current semantics. Do not show invented KPI cards or hardcoded counts.

Suggested labels:
- माल की उपलब्ध मात्रा
- कम माल वाले उत्पाद
- एक्सपायरी पर ध्यान दें
- बैच का विवरण
- पूरी सूची देखें

A low-stock alert may offer a route to the relevant stock/purchase workflow, but it must not create a purchase or change stock automatically.

### 4.3 Task B — माल दर्ज करें

Show only two clear entry choices:

- **नई खरीद दर्ज करें**
- **पहले से रखा माल दर्ज करें** (opening stock)

Keep purchase and opening stock as separate workflows, registers, and business concepts. Do not combine them into one form.

Purchase flow should retain the existing fields and workflow:
1. Select supplier.
2. Select product(s).
3. Enter quantity and existing purchase details.
4. Enter batch, expiry, and tax details where applicable.
5. Review the document.
6. Save as draft or complete the existing authorized posting action.

Opening stock must retain its existing one-time/batch rules and separate register.

Use progressive disclosure for optional details only where this does not hide required compliance or business information. Explain clearly:
- **अधूरा:** saved document, not yet reflected in stock.
- **स्टॉक में दर्ज:** successfully posted according to the existing workflow.

Keep a concise purchase history/register link inside this workspace instead of exposing multiple register tabs on the main page.

### 4.4 Task C — वापसी या खराब माल

Ask a plain-language question:

**आपके माल के साथ क्या हुआ?**

Two distinct choices:
- **सप्लायर को माल लौटाना है**
- **माल खराब हो गया या एक्सपायर हो गया**

Keep the underlying workflows separate.

Supplier return:
- Only eligible posted purchase batches may be selected under current rules.
- Preserve supplier eligibility and inactive-supplier restrictions.
- Retain current return quantities, validation, draft, posting, and audit behavior.

Damage/expiry:
- Select the existing product/batch context.
- Capture the currently supported quantity and reason/details.
- Preserve current posting and stock-decrease behavior.

Keep each register available within its respective workspace. Do not move customer-return entry here; customer returns continue through the existing sales workflow.

### 4.5 Task D — स्टॉक मिलाएँ

Purpose: help the user compare physical quantity with the quantity shown in the application.

Plain-language explanation:
**दुकान में जितना माल है, ऐप में भी उतना ही दिखना चाहिए।**

Reconciliation flow:
1. Select product or existing supported scope.
2. Show current system quantity.
3. Enter/count physical quantity using the existing workflow.
4. Explain the difference clearly.
5. Capture the currently required reason/details.
6. Save/review using the existing reconciliation behavior.

Critical separation:
- Reconciliation displays and records the difference according to current behavior.
- Adjustment is a distinct authorized operation that changes stock only through the existing posting process.
- Never silently convert a reconciliation difference into an adjustment.
- Never auto-post a correction.

Keep adjustment history and reconciliation history accessible in this workspace, without placing every action button on the landing page.

### 4.6 Secondary area — अन्य काम

Place less frequent utilities here:
- Stock movement/history register.
- Supplier directory.
- Inventory settings, subject to existing authorization.

These must remain discoverable. Do not remove routes, records, actions, or role capabilities.

---

## 5. Proposed Inventory Reports information architecture

Reports landing page title: **माल का हिसाब**  
Introductory helper: **आप किस चीज का हिसाब देखना चाहते हैं?**

Show four plain-language questions:

1. **दुकान में कितना माल है?**
   - Product/stock report
   - Batch stock report

2. **किस माल पर ध्यान देना है?**
   - Low-stock report
   - Expiry report

3. **माल कब आया और कब निकला?**
   - Purchase report
   - Stock movement report

4. **कितना माल वापस या खराब हुआ?**
   - Customer returns report
   - Supplier returns report
   - Adjustment report
   - Damage/expiry report

Each question opens a focused report selection/workspace. Do not merge distinct datasets into one table.

### 5.1 Report screen layout

Each report screen should have:
1. Clear report title.
2. One-line explanation in simple Hindi.
3. Only the filters supported by that report's existing API.
4. An optional **और फ़िल्टर** disclosure for less-used supported filters.
5. Existing summary values, only when supplied and semantically correct.
6. The report table/list.
7. Existing pagination and loading/error/empty states.

Keep all report content read-only.

### 5.2 Filter rules

- Do not show irrelevant filters for a selected report.
- Keep the most common supported filter(s) visible.
- Place less-used supported filters under **और फ़िल्टर**.
- Apply and reset behavior must remain explicit and understandable.
- Summary and rows must use the same applied filters.
- Do not introduce new date ranges, statuses, source filters, or search semantics unless already supported.
- Do not change pagination API contracts.

### 5.3 Summary rules

- Do not invent KPI cards or counts.
- Do not add quantity totals across unlike units.
- If quantities are summarized, preserve unit grouping from the existing report contract.
- Do not imply that a report summary is a financial valuation unless the current API explicitly defines it as such.
- Empty reports should show a useful message and a way to adjust supported filters.

---

## 6. Duplicate information and cross-navigation

Use a concise operational summary plus a link to the complete list/report.

| Operational location | Full report | Treatment |
|---|---|---|
| Stock overview low-stock alert | Low-stock report | Show count/short preview only if available; link to full list |
| Stock overview expiry alert | Expiry report | Show concise attention summary; link to full list |
| Available stock | Product/stock report | Operational list stays in Stock Management; report remains read-only |
| Product batch detail | Batch stock report | Show contextual detail; link to full report |
| Purchase register | Purchase report | Operational create/view/post stays in Stock Management; report stays read-only |
| Movement history | Stock movement report | Preserve history; avoid duplicating the full list on landing |
| Supplier return register | Supplier return report | Operational workflow and read-only report remain separate |
| Adjustment register | Adjustment report | Preserve write workflow and read-only report |
| Damage/expiry register | Damage/expiry report | Preserve write workflow and read-only report |

A cross-link must open the relevant existing destination without bypassing authorization or tenant scoping. Do not duplicate full datasets on the same screen without a clear task reason.

---

## 7. Action hierarchy and interaction rules

For every screen:
- One clear primary action for the current task.
- Secondary actions only when they are relevant to that screen.
- Rare actions inside a clearly labelled **अन्य विकल्प** or record detail.
- Do not show all actions for all records at once.
- Avoid ambiguous icon-only actions; use text labels or accessible names.
- Destructive or stock-impacting actions must not be visually confused with routine navigation.
- Show confirmation and a clear result for existing posting/correction actions.
- Do not add confirmation steps to harmless navigation or ordinary filters.
- Keep disabled states and reasons understandable.
- Preserve all current validation and server-side authorization.

Do not hide a capability so deeply that an authorized user cannot discover it. Secondary placement must remain predictable and searchable through clear labels.

## 8. Language and terminology

Prefer these labels in user-facing primary navigation:

| Technical/current term | Preferred plain-language label |
|---|---|
| Inventory | माल का हिसाब |
| Stock Movement | माल का आना-जाना / पुराना हिसाब |
| Reconciliation | स्टॉक मिलाएँ |
| Adjustment | मात्रा में सुधार |
| Write-off | खराब / एक्सपायरी माल दर्ज करें |
| Supplier Return | सप्लायर को माल लौटाएँ |
| Opening Stock | पहले से रखा माल |
| Available Quantity | उपलब्ध मात्रा |
| Draft | अधूरा |
| Posted | स्टॉक में दर्ज |
| Batch | बैच (जहाँ जरूरी हो, सहायता टेक्स्ट दें) |

Use familiar language without changing machine values, API payloads, enum values, or persisted data. Avoid over-translating terms that users already understand; validate wording during the final usability review.

---

## 9. Desktop and mobile behavior

### Desktop/laptop
- Four primary task destinations should be visually clear without a crowded row of peer-level tabs.
- Keep data-dense registers as tables where appropriate.
- Keep search and supported filters grouped near the list.
- Avoid repeated full lists, duplicated summaries, and unnecessary action columns.
- Keep content width and spacing readable; do not stretch every control across the screen.
- Keep primary action placement consistent.

### Mobile
- Present primary tasks as large, clearly labelled touch-friendly choices.
- Use one-column forms and labelled cards for dense records where appropriate.
- Avoid page-level horizontal scrolling.
- Keep important status, quantity, and product identity visible without requiring users to infer column headings.
- Use expandable details for secondary fields.
- Keep Save, Back, and Close actions reachable and obvious.
- Use sticky drawer actions only if consistent with existing application patterns and does not obscure content.

### Responsive acceptance widths
Test at 320px, 360px, 390px, and 430px, plus common laptop and desktop widths. Target 44–48px touch targets for primary controls.

---

## 10. Role and access behavior

- Staff remains view-only wherever currently defined.
- Manager and Owner retain exactly their current manage permissions.
- Existing Owner-only settings remain Owner-only.
- Existing category, unit, and barcode permissions remain unchanged.
- UI visibility is not a replacement for backend authorization.
- Reports remain read-only for every role.
- Do not alter tenant isolation or policy behavior.

---

## 11. Accessibility, feedback, and screen states

Every task workspace and report must provide:
- Clear page title and one-line purpose.
- Visible labels for inputs; placeholders are not labels.
- Keyboard-accessible controls and visible focus.
- Accessible names for icon buttons.
- Loading state that does not look like an empty result.
- Empty state that explains what the user can do next.
- Error state with a useful retry path where safe.
- Success feedback after save/post using the existing response.
- Field-level validation messages.
- No color-only status communication; pair color with text.
- Clear distinction between saved draft and stock-posted document.

---

## 12. Implementation phases

Implementation must be split into reviewable PRs. The phases below are proposals; each phase must inspect the actual existing code and API before editing.

| Phase | Scope | Deliverable |
|---|---|---|
| 1 | Stock Management landing/navigation | Four primary tasks and secondary area; preserve all destinations |
| 2 | माल देखें | Stock overview, concise alert summaries, contextual batch details |
| 3 | माल दर्ज करें | Purchase/opening-stock entry points and focused workspace |
| 4 | वापसी या खराब माल | Supplier-return and damage/expiry task entry points |
| 5 | स्टॉक मिलाएँ | Reconciliation and adjustment presented as distinct tasks |
| 6 | अन्य काम | History, supplier, settings discoverability and consistency |
| 7 | Reports landing/navigation | Four plain-language report questions |
| 8 | Report workspaces | Per-report filters, summaries, tables/cards, empty/error states |
| 9 | Consistency polish | Hindi wording, action hierarchy, desktop/mobile consistency |
| 10 | Integrated verification | Automated checks and one complete browser test pass after all phases merge |

For each implementation PR:
1. Inspect existing route, DOM hooks, JavaScript behavior, tests, and API contract.
2. Keep the diff scoped to the approved phase.
3. Add/update tests for changed interactions and responsive behavior where practical.
4. Run formatting, relevant tests, full CI, and frontend build checks.
5. Review the diff specifically for business-rule/API/database/permission changes.
6. Do not merge without explicit user approval.

Do not perform browser testing after each phase. Complete all phases, merge in dependency order after approval, then run one integrated desktop/laptop and mobile browser test pass on `main`.

---

## 13. Final acceptance criteria

The redesign is complete only when:

### Stock Management
- A shopkeeper can identify the four primary tasks without learning internal section names.
- Available stock is the default, understandable entry point.
- Low-stock and expiry attention is concise and links to the complete relevant list.
- Purchase and opening stock remain distinct and safe.
- Supplier return and damage/expiry remain distinct and safe.
- Reconciliation never silently adjusts stock.
- Adjustment and posting retain existing authorization and confirmation behavior.
- History, supplier, settings, batches, and all existing registers remain discoverable.

### Inventory Reports
- A shopkeeper can choose a report by understanding the question it answers.
- All ten existing reports remain accessible and read-only.
- Filters are relevant to the selected report and supported by its API.
- Summaries never misrepresent data or combine unlike units.
- Empty, loading, and error states are understandable.
- Desktop tables and mobile cards preserve the information needed to interpret each record.

### Overall
- Fewer peer-level choices and less repeated full-list presentation.
- No loss of functionality or discoverability.
- Clear Hindi language and one obvious primary action per task.
- Desktop and mobile both become simpler.
- No changes to stock, financial, batch, FEFO, posting, permissions, tenant, or audit behavior.
- Full automated CI is green and final integrated browser testing passes.

## 14. Review questions before implementation

The following must be confirmed during code review and integrated testing, not guessed:
- Which existing stock overview data sources can safely populate the landing page without a new endpoint?
- Which report filters are actually supported per report?
- Which counts/summaries are supplied by existing responses and can be labelled accurately?
- Which current drawers can be reused without changing their business workflow?
- Are all secondary destinations discoverable for every authorized role?
- Does the four-task navigation reduce cognitive load on both desktop and mobile?

**This document is a proposed UX specification. It does not authorize or perform application-code changes.**
