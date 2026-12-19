# IntelliRide AI Agent user guide

## Get started

Open **AI Agent** in the IntelliRide sidebar. Type in ordinary words and press Enter to send. Press Shift+Enter for a new line. Use the history icon to reopen a saved conversation and the plus icon to start a new one. The optional floating launcher is in **Settings → Floating Tools**.

Try **“What can you do?”** to see what your account can access. For guidance, ask **“How does a return become an invoice?”** or **“What should I check before a handover?”**

## Look up current records

- “Show current active rentals.” A confirmed booking becomes an active rental after handover.
- “Who currently has our vehicles?” or “Who has the Toyota Aqua?” If several vehicles match, choose the registration.
- “Show rentals due tomorrow” or “Show overdue rentals.”
- “Show the available vehicles.” Use the calendar and time fields for future availability.
- “Show all vehicle brands,” “Show all vehicle models,” or “How many customers are registered?”
- “Show confirmed bookings,” “Show outstanding invoices,” or “Show today’s payments.”

## Build a report

Say what to measure and how to group it. A date or a comparison makes the result easier to read. You can ask questions that have no dedicated report page.

| Question | What it asks the Agent to do |
| --- | --- |
| Which customer generated the highest revenue? | Rank customers by invoiced rental revenue excluding tax. |
| Show customers who rented QA Brand vehicles. | Group qualifying rental handovers by customer and filter by the named brand. Use your own brand name. |
| Which vehicles have never been rented? | Match fleet registrations with their lifetime rental history and show zero-count vehicles. |
| Break down collected payments by transmission and payment method. | Group actual rental payment events by those two fields. |
| Compare this month’s revenue with last month’s revenue. | Compare the two months by invoice issue date. |
| Show booking counts by weekday. | Group booking dates by weekday and compare the counts. |
| How many vehicles does each fuel type have? | Compare registered fleet counts by fuel type. |
| Show payments between two dates. | Open the date range filter; choose the start and end and select Generate report. |

Use the **How these figures are calculated** section to see what a measure includes. **Recognized Revenue** is invoice revenue excluding tax. **Collected payments** are money received, including advances and invoice receipts. **Outstanding balance** is the current balance after advances, receipts and deposits applied to an invoice. Refundable deposits held separately are excluded from both recognised revenue and collected rental payments.

Use **Rental history** on a customer or vehicle report row to see the related rental records. You can say **“Show the first customer’s rental history”** while looking at a customer ranking. The history is a new report with its own date and result context. The earlier report remains available in the chat.

Use **Download CSV** on the report you want to save. Reopening a past report retrieves the current records with its saved plan and dates. For a broad query with more than 1,000 result rows, narrow your date range or grouping before exporting.

## Prepare a business change

1. Ask for a supported operation, such as **“Create a fuel type”**, **“Add a vehicle feature called Bluetooth Connectivity”**, or **“Create a booking for tomorrow.”**
2. Fill in the requested fields. For a draft booking, choose the customer, pickup, return, available vehicle and rental package.
3. Select **Review**. Check the preview and, for a draft booking, the quoted price and refundable deposit.
4. Confirm the change or choose **Edit details** or **Cancel**. The Agent reports the saved name or booking reference when the operation succeeds.

The Agent prepares brand, customer, fuel type, transmission type, feature, category and draft booking records in the conversation. Vehicle, vehicle model and rental package requests open their normal application forms. To edit existing records, confirm a booking, hand over or return a vehicle, or record a payment, use the corresponding IntelliRide screen. A draft booking does not reserve a vehicle.

## When the Agent needs help

If a question is unclear, say which records you mean and what you want counted or compared. Choose only dates, filters, or records you can see in the workspace. A query may return an empty report when no records match. An unavailable or failed report will ask you to retry, simplify the report, or check your access. Keep credential and identity document details out of the chat. Use the existing operations pages when a measure or action is unavailable in your account.
