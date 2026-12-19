# IntelliRide Agent capabilities

See the [user guide](../docs/INTELLIRIDE_AI_AGENT_USER_GUIDE.md) and [technical capability matrix](../docs/INTELLIRIDE_AI_AGENT_TECHNICAL_MATRIX.md) for configurable reports, registry forms, and the exact coverage of each module.

The Agent recognises explicit creation requests and their target records before model planning. Ollama selects an allowed read or knowledge tool for other requests. Laravel authorises each tool and runs all queries and writes. Private business rows stay in Laravel. The existing IntelliRide AI Chatbot keeps its own interface and provider.

| Module | What the Agent can do |
| --- | --- |
| Vehicle brands | List and search, prepare brand name, country and status, confirm or cancel. Open the existing form for a logo upload. |
| Vehicle models | List or search by model or brand. Open the existing model creation form. |
| Vehicle register | Count and search vehicles, check current or scheduled availability, identify the active renter of a selected vehicle, report utilisation, and open the existing vehicle registration form. |
| Categories, fuel types, transmissions and features | Explain how the lookup screens work. |
| Customers | Count all registered customers, search, list and report registration dates. Preview, confirm and cancel a customer registration. |
| Rental packages | List or search by package or assigned vehicle. Open the existing package creation form. |
| Bookings | Report booking history and confirmed bookings. In chat, select an active customer, pickup and return, available vehicle and eligible package. Review the quote and explicitly save a draft. The full Booking form remains available for advanced options. |
| Rental handover and active rentals | Explain handover rules. List active, due and overdue rentals with vehicle, customer, package and scheduled times. |
| Vehicle returns and completed rentals | Explain the assessment and finalisation workflow. Report completed rentals. |
| Invoices, payments and finance | Report unpaid and outstanding invoices, received rental cash by payment method, and recognised revenue. Financial grants apply to reporting. |
| Reports | Choose report periods and supported customer, vehicle, booking status and payment-method filters. Review, page and export earlier authorised reports with their original filters. |
| Dashboard | Explain dashboard filters and the difference between recognised revenue, collections and deposits. |
| Users, messages, notifications and settings | Explain the corresponding screens. Account administration and private workspace actions use their normal pages. |

Write actions performed inside the Agent cover vehicle brand, customer, fuel type, transmission type, vehicle feature, vehicle category, and draft booking creation. The other creation entries open the app’s existing forms, where the operator reviews and submits the record. The Agent does not update existing business records or independently change booking, rental or payment status.

The launcher and full workspace share conversation state. New conversations retain encrypted turns for up to 30 days. Up to 50 recent conversations are available from the history menu. A previous report can be rerun using its original filters, so rows may reflect subsequent data changes. Each report and CSV rechecks its original permissions. CSV exports are capped at 1,000 rows. Availability reports paginate the same query used by the booking selector. The selector itself continues to show up to 20 results per search. Confirmations expire after 10 minutes and refer to the exact validated payload. Request failures returned by the Agent service also appear in the saved transcript.

## API and storage

| Method and path | Behaviour |
| --- | --- |
| `GET /api/ai/agent/capabilities` | Signed-in user's permitted tools and local model availability |
| `POST /api/ai/agent/chat` | Classifies a request and appends entries to a conversation |
| `GET /api/ai/agent/conversations` | Lists the signed-in user's recent conversations |
| `GET /api/ai/agent/conversations/{id}` | Reopens a conversation, its current report and pending action |
| `GET /api/ai/agent/conversations/{id}/report` | Reads a report page or authenticated CSV. Use `report_id` for an earlier report. |
| `POST /api/ai/agent/conversations/{id}/filters` | Applies the date, record, and status choices on an authorised card |
| `POST /api/ai/agent/conversations/{id}/prepare` | Validates an exact brand, customer, or booking draft |
| `POST /api/ai/agent/conversations/{id}/resolve` | Confirms or cancels a staged action |
| `GET /agent/health`, `POST /agent/chat` | Internal FastAPI health and planning routes, authenticated by the configured bearer token |

MySQL stores owner-scoped metadata in `agent_conversations_tb`, typed action receipts in `agent_actions_tb`, and independent encrypted turns in `agent_messages_tb`. Existing transcript entries are read for backward compatibility. The scheduled `intelliride:clear-expired-agent-context` command redacts expired encrypted content. A unique brand-name index enforces the normal uniqueness rule when two operators submit at the same time. Confirmed or cancelled write actions are audited through IntelliRide's existing authorization audit table.
