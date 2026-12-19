# Inventory UX Blueprint — Phase 1

**Status:** Phase 1 working specification for review  
**Base:** `main` at `be137dd2cbbce699e5e58d3cd5db8fe26def3972`  
**Scope:** Product Master, Stock Management, Inventory Reports  
**Change type:** Documentation only. No application code or business logic changed.

## 1. Product objective

Make inventory work understandable to a small-shop owner or staff member who is not comfortable with technical software. The user should be able to answer these questions without learning inventory terminology:

1. What products do I sell?
2. How much stock is available?
3. What goods came in?
4. What goods went out, were returned, damaged, or expired?
5. Is there any stock that needs attention?
6. Where can I see the history?

The experience must work well on both desktop/laptop and mobile. Mobile-first is a requirement, not a mobile-only redesign. Desktop must also lose unnecessary duplication, clutter, and inefficient navigation.

## 2. Non-negotiable boundaries

This initiative is a presentation and interaction redesign only.

- Keep existing routes, API contracts, controllers, services, models, database schema, calculations, and persisted records unchanged.
- Do not change stock ledger semantics, FEFO, batch allocation, expiry rules, stock balance calculations, purchase posting, opening-stock rules, adjustment posting, write-off posting, supplier-return rules, customer-return behavior, permissions, tenant isolation, or audit history.
- Do not remove a capability merely because the same information is visible in a report.
- Do not add filters unless the current endpoint already supports them.
- Keep report screens read-only.
- Keep the existing Tabler theme, layout, components, drawer patterns, and established app conventions. Do not introduce a new design system.
- If a desired UX improvement requires a backend/API/business-rule change, stop and request explicit approval.
- Preserve role behavior: Staff remains view-only where currently defined; Owner/Manager write access and existing category/unit/barcode permissions remain unchanged.

## 3. Current workspace inventory

### 3.1 Product Master

Current web route: `/inventory/products`

Current responsibilities:
- Product list and search by product, code, or barcode.
- Active/inactive product visibility.
- Product create/edit through the existing action drawer.
- Product category and unit selection.
- Barcode management, including camera scanning where supported.
- Existing role-based create/manage actions.

Related existing routes:
- `/inventory/categories`
- `/inventory/units`

### 3.2 Stock Management

Current web route: `/inventory/stock`

Current 11 sections:
1. चेतावनियाँ
2. उपलब्ध स्टॉक
3. खरीद
4. ओपनिंग स्टॉक
5. स्टॉक एडजस्टमेंट
6. डैमेज / एक्सपायरी
7. स्टॉक हिसाब
8. स्टॉक मिलान
9. सप्लायर
10. सप्लायर वापसी
11. सेटिंग

Current responsibilities include current stock/batch visibility, low-stock and expiry alerts, purchase and opening-stock documents, manual stock adjustments, damage/expiry write-offs, immutable movement history, reconciliation visibility, supplier management, supplier returns, and stock settings.

### 3.3 Inventory Reports

Current web route: `/inventory/reports`

Current 10 reports:
1. उत्पाद / स्टॉक
2. बैच स्टॉक
3. कम स्टॉक
4. एक्सपायरी
5. खरीद
6. स्टॉक हिसाब
7. ग्राहक वापसी
8. सप्लायर वापसी
9. एडजस्टमेंट
10. डैमेज / एक्सपायरी

Reports are read-only. Existing report API and documented report contracts define which filters and summaries are available. UI work must not imply that a report can edit or post a record.

## 4. Information architecture proposal

The current 11 stock sections and 10 report choices expose too many peer-level choices. Reorganize the navigation into task-oriented groups while retaining access to every existing capability.

### 4.1 Stock Management — proposed groups

| Group | Existing capabilities placed here | Primary user question |
|---|---|---|
| **स्टॉक की स्थिति** | Available stock, low-stock alerts, expiry alerts, batch details | अभी कितना माल बचा है और किस पर ध्यान देना है? |
| **माल की आवक** | Purchase register/create, opening-stock register/create | दुकान में नया माल कैसे आया? |
| **वापसी और खराब माल** | Supplier return, damage/expiry register | कौन-सा माल वापस गया या खराब हुआ? |
| **स्टॉक में सुधार** | Adjustment register/create, reconciliation | गिनती और सिस्टम के स्टॉक में अंतर है? |
| **स्टॉक का हिसाब** | Immutable stock movement history | स्टॉक में कब और किस वजह से बदलाव हुआ? |
| **सप्लायर और सेटिंग** | Supplier directory, existing inventory settings | सप्लायर या स्टॉक की व्यवस्था कहाँ है? |

Notes:
- This is a navigation grouping, not a change to data ownership or workflows.
- Keep purchase and opening stock as separate actions and registers. Their business meaning and existing rules differ.
- Keep reconciliation distinct from adjustment. Reconciliation shows differences; it must not silently change stock.
- Supplier return must continue to originate only from an eligible posted purchase batch under the existing rule.
- Customer return entry remains in its current sales/customer-return workflow. The Inventory Reports customer-return report remains read-only.
- The current available-stock view should be the central stock overview. Batch details can remain expandable within the product row, subject to mobile readability.
- Alerts should be visible from the stock overview without forcing users to understand a separate technical workflow.

### 4.2 Inventory Reports — proposed groups

| Group | Existing reports | User question |
|---|---|---|
| **माल की स्थिति** | Product/stock, batch stock | कितना माल उपलब्ध है? |
| **ध्यान देने वाला माल** | Low stock, expiry | किस माल को जल्दी मंगाना या देखना है? |
| **माल का लेन-देन** | Purchase, stock movement | माल कब आया और कब निकला? |
| **वापसी और सुधार** | Customer return, supplier return, adjustment, damage/expiry | क्या वापस हुआ, बदला या खराब हुआ? |

Notes:
- Keep all 10 report definitions and read-only behavior.
- Do not merge different report datasets into one ambiguous table.
- Keep the selected report title and a one-line explanation visible.
- Show only filters supported by that report's current API contract.
- Keep report summary and table synchronized to the same applied filters.
- Never add a combined quantity total across unlike units. Preserve unit-grouped quantity summaries where applicable.

## 5. Duplicate presentation and safe treatment

The following overlaps are intentional read/write versus read-only views. They are not permission to delete capabilities.

| Operational view | Overlapping report | UX treatment |
|---|---|---|
| Low-stock alerts | कम स्टॉक | Show alert in stock overview; provide a clear “पूरी रिपोर्ट देखें” route/link. |
| Expiry alerts | एक्सपायरी | Show actionable alert summary; report provides the full read-only list. |
| Available stock | उत्पाद / स्टॉक | Make stock overview the operational entry point; report remains a filtered/read-only view. |
| Expanded batch details | बैच स्टॉक | Keep quick batch visibility in stock; link to full batch report for analysis. |
| Purchase register | खरीद | Keep create/view/post workflow in stock; report remains read-only with its supported summaries/filters. |
| Stock movement history | स्टॉक हिसाब | Keep immutable operational history; report remains read-only. |
| Supplier return register | सप्लायर वापसी | Keep create/view/post workflow in stock; report remains read-only. |
| Adjustment register | एडजस्टमेंट | Keep create/view/post workflow in stock; report remains read-only. |
| Damage/expiry register | डैमेज / एक्सपायरी | Keep create/view/post workflow in stock; report remains read-only. |

General rules:
- Do not display the same full dataset twice on the same screen unless there is a clear user benefit.
- Prefer a concise count/status/preview plus a link to the full register/report.
- Links must preserve the current report/record permissions and tenant boundaries.
- Do not remove the audit trail, registers, or read-only reports.

## 6. Screen-level UX specification

### 6.1 Product Master

**Desktop/laptop**
- Keep the product list as the primary content area.
- Keep search and active/inactive selection together in a compact toolbar.
- Keep “नया उत्पाद” as the single primary action for users who can create.
- Prioritize columns: product name, unit, selling price, stock/minimum stock only if already supplied by the existing list response, status, and available actions.
- Do not add stock columns by inventing a data source. Confirm current rendered table/API fields before implementation.
- Put secondary operations such as barcode management in the product row/detail actions rather than competing with the primary create action.
- Avoid inline technical identifiers unless they help the shopkeeper identify a product.

**Mobile**
- Render each product as a readable card/stacked row, not a squeezed desktop table.
- Product name first; selling price and unit easy to scan; status and secondary details below.
- Keep the primary action easy to reach without making it compete with every row action.
- Use a full-width or near-full-width drawer/form on narrow screens, with one field per row.
- Inputs and action controls should have comfortable touch height (target approximately 44–48px).
- Search should be full width; status selection should be compact and clearly labelled.

**Form principles**
- Required fields must be visually distinguished from optional fields.
- Keep product name, selling price, and unit as the main product identity/transaction fields.
- Keep optional product code/category/minimum stock grouped as additional details, without changing current required/optional validation.
- Keep barcode management as a separate, clearly named action.
- Preserve inactive-product exclusion from sale selection and all existing role restrictions.

### 6.2 Categories and Units

**Desktop/laptop**
- Keep separate existing management pages and permission gates.
- Use consistent list, search, status, create/edit patterns.
- Make unit code/group secondary to the human-readable unit name.

**Mobile**
- Use stacked list rows/cards with clear active/inactive status.
- Avoid narrow tables and tiny action buttons.
- Keep create/edit drawer forms single-column.

**Boundary**
- Do not combine category and unit records or change their independent permissions.
- Do not alter standard/custom unit rules or active/inactive behavior.

### 6.3 Stock Management overview

**Desktop/laptop**
- Replace the long row of 11 equal-weight tabs with the proposed task groups.
- The active group should show its title, short explanation, and relevant content.
- Use a consistent content header: title/explanation on the left, one primary action on the right when permitted.
- Avoid repeating a full alert table if the same screen already shows the complete stock list; use concise alert summaries and links where practical.
- Keep filters next to the list they control.
- Keep registers visually consistent: date/document, supplier or relevant party, status, quantity/item count, and actions as supported by existing data.
- Use clear separation between operational actions and read-only inspection.

**Mobile**
- Use a compact group selector or vertically stacked group navigation; do not force users to swipe across 11 tabs.
- Show the active group content directly below the selector.
- Keep one primary action prominent at a time.
- Convert wide registers to stacked cards with the most useful facts first.
- Move secondary metadata (creator, internal document number, technical source) into expandable details where appropriate.
- Ensure filters wrap or stack cleanly; avoid horizontal page overflow.
- Use sticky drawer footer actions only where consistent with existing drawer behavior and safe-area spacing.

### 6.4 Stock operation forms and registers

Use the same visual language and interaction pattern across forms, without merging their business workflows.

| Existing operation | Main UX improvement | Preserve |
|---|---|---|
| Purchase | Clear sequence: purchase details → products/quantities → batch/tax details → save/post action | GST/ITC behavior, supplier snapshot, draft/post semantics, tax calculations and posting rules |
| Opening stock | Explain that this records starting stock; keep supplier out of this register/form where currently absent | One-time product-batch opening rule, current document workflow |
| Adjustment | Plain-language choice for quantity increase/decrease; make reason prominent | Existing permitted reasons, batch rules, draft/post behavior |
| Damage/expiry | Make “खराब माल” and “समाप्त माल” understandable; show selected product/batch and quantity clearly | Existing write-off types, batch validation, posting behavior |
| Supplier return | Explain selection from original purchase/batch; show source purchase context clearly | Only eligible posted purchase batch; inactive supplier remains unselectable where existing logic requires |
| Reconciliation | Explain “सिस्टम में मात्रा” versus “जाँच में मिली मात्रा” and show difference clearly | Read-only reconciliation; no automatic stock correction |
| Stock movement history | Use plain-language inward/outward and reason labels; keep traceability in details | Immutable movement rows and source/actor audit data |
| Supplier directory | Make supplier name and active state primary; keep management actions permission-gated | Existing supplier lifecycle and permissions |

Status language:
- Present Draft as **अभी सेव है** or **अभी पोस्ट नहीं हुआ** with the existing state retained internally.
- Present Posted as **स्टॉक में दर्ज** or **पोस्ट हो चुका है**, after verifying the exact action meaning for each document.
- Never hide a Draft/Posted distinction; it affects whether stock changed.
- Confirmation copy must state the real consequence, e.g. posting a purchase adds stock, where that is the existing behavior. Do not imply that merely saving a draft changes stock.

### 6.5 Inventory Reports

**Desktop/laptop**
- Replace 10 flat peer buttons with four report groups.
- Keep the report name, purpose sentence, filters, summary, and result list in a predictable order.
- Show only applicable filters for the selected report, based on existing API support.
- Remove irrelevant status/date controls from reports that do not support them; do not send unsupported query parameters.
- Make applied filters visible and make reset behavior predictable.
- Keep pagination and page-size controls close to the report table.
- Hide internal IDs/source keys from the default view unless they are required to identify or audit a record; preserve access to traceability in details if the existing UI already supports it.

**Mobile**
- Report group selection should not create a horizontally scrolling strip of 10 controls.
- Put report selection in a compact, labelled selector or grouped list.
- Show important summary counts before the result list.
- Stack filters in a clear sequence and provide a clear “लागू करें” action only where the existing behavior requires it.
- Render rows as cards/stacked facts with labels; avoid horizontal scrolling for ordinary report reading.
- Keep document numbers, status, date, product, quantity/unit and amount visible according to each report's purpose.
- Ensure summary values are readable and never combine unlike units.

### 6.6 Drawers, feedback, and states

- Reuse the existing action drawer component.
- Drawer title must describe the task, not a technical entity name.
- The first visible field should be the most important field for that task.
- On mobile, fields stack; labels remain visible; controls are not smaller than the app's established accessible touch sizing.
- Save/post actions must be distinct where they have different consequences.
- Error messages should identify the field or action and give a next step in simple Hindi.
- Empty states should say what the user is seeing and, where permitted, what they can do next.
- Loading states should not look like an empty result.
- Refresh actions should have understandable labels and must not reset filters unexpectedly.

## 7. Language and content rules

Prefer everyday Hindi. Use a familiar English term only when it is already widely understood by the target shopkeeper or cannot be replaced without ambiguity.

| Avoid as primary user-facing wording | Prefer |
|---|---|
| Inventory | स्टॉक / माल |
| Product Master | उत्पाद |
| Adjustment | स्टॉक में सुधार / मात्रा सुधार |
| Reconciliation | स्टॉक मिलान |
| Movement | स्टॉक का हिसाब / आवक-जावक |
| Write-off | खराब या समाप्त माल दर्ज करें |
| Supplier | माल देने वाला / सप्लायर (choose one consistent term) |
| Draft | अभी पोस्ट नहीं हुआ |
| Posted | स्टॉक में दर्ज |
| Items Count | उत्पादों की संख्या |
| Creator | दर्ज करने वाले |
| Direction | माल आया / माल गया |

Do not translate stable product names, legal/tax labels, or document states in a way that changes meaning. Explain GST/ITC only where the user needs to make a choice, using existing terminology and behavior.

## 8. Responsive design and accessibility acceptance

### Desktop/laptop
- No unnecessary navigation duplication or large empty areas.
- Main action is visually dominant but not oversized.
- Tables have sensible column priority and readable row actions.
- Filters do not consume excessive vertical space.
- Content remains aligned with the existing Tabler layout and app spacing.
- At common laptop widths, important columns and actions remain usable.

### Mobile
- No page-level horizontal overflow at 320px, 360px, 390px, and 430px widths.
- Primary actions and form controls have approximately 44–48px minimum touch height where practical.
- One-column forms and clear section spacing.
- No tiny tab targets or long horizontal tab strips.
- Cards show key facts without requiring a horizontal scroll.
- Drawers fit viewport height, allow scrolling, and keep actions reachable.
- Text wraps naturally; long product names/document references do not break layout.

### Both
- Keyboard focus and accessible names remain available.
- Active navigation state is clear.
- Buttons use action verbs and distinguish primary from secondary actions.
- Success/error/empty/loading states are explicit.
- Existing theme, icon font, and Tabler component conventions are retained.

## 9. Role and permission review

| Role | Expected presentation |
|---|---|
| Owner | Existing full inventory management and reports access, according to current policies |
| Manager | Existing permitted product/category/barcode/stock operations and reports |
| Staff | View-only inventory access where currently authorized; no new create/edit/post controls |

UI visibility is not authorization. Existing backend policy checks remain authoritative and unchanged.

## 10. Implementation order after blueprint approval

1. Product Master and its categories/units screens.
2. Stock Management navigation and stock overview.
3. Purchase/opening/adjustment/write-off/supplier-return forms and registers.
4. Inventory Reports grouping, filters presentation, summaries and mobile result cards.
5. Cross-module consistency and regression QA.

Each implementation phase must include desktop and mobile review. No phase is accepted solely because the mobile page fits the viewport.

## 11. Acceptance checklist for Phase 1

- [ ] All current product, stock, and report capabilities are mapped.
- [ ] Every overlap is classified as duplicate presentation versus distinct workflow.
- [ ] Proposed navigation groups retain all current capabilities.
- [ ] Desktop and mobile behavior is defined for each screen class.
- [ ] Report filter presentation is constrained by existing contracts.
- [ ] Owner/Manager/Staff visibility remains unchanged.
- [ ] No backend/API/database/business-rule changes are proposed.
- [ ] Existing Tabler components and app conventions are retained.
- [ ] User review and approval is obtained before implementation begins.

**Phase 1 deliverable:** this blueprint.  
**Phase 1 status:** ready for user review; no application code changed.
