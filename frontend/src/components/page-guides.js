export const formGuides = {
  "Amend confirmed booking dates": [
    "Amend confirmed booking dates",
    "Move a confirmed booking before handover while retaining the customer, vehicle and agreed pricing terms.",
    [
      "Choose the new pickup and return times. Review the updated quote and availability before submitting.",
      "Enter the reason for the date change and confirm the new window. Availability is checked again when the change is saved.",
      "For older bookings without a stored minimum rental duration, keep the same number of rental units when moving the dates.",
    ],
  ],
};

export const pageGuides = {
  "/dashboard": [
    "Operations dashboard",
    "See current fleet, booking and return activity alongside financial results for the selected period.",
    [
      "Use the date range and refresh to update revenue, collections, scheduled pickups and rental starts. Fleet availability, open balances and upcoming queues remain current.",
      "Read Active rentals as vehicles currently with customers, Today’s bookings as confirmed pickups scheduled today, Vehicles available as fleet ready and free of reservations or calendar blocks, and Returns due today as active rentals due back today.",
      "Compare invoice revenue before tax with rental collections from advances and invoice payments. Outstanding balances are amounts still owed on issued invoices. Security deposits are shown separately.",
      "Use the fleet breakdown to see recorded vehicle statuses and the share currently rented. Booking status and payment methods reflect the selected period. Open an item in Upcoming pickups or Expected returns to see its record when your permissions allow it.",
      "Use the quick actions to reach common work. The attention panel highlights overdue rentals, inspections, expiring documents and maintenance."
    ]
  ],
  "/booking-management/manage": [
    "Bookings and availability",
    "Quote, reserve or amend a vehicle for a customer.",
    [
      "Choose the customer and pickup and return dates. Select an available vehicle and a matching rental package.",
      "Review the calculated quote and record an advance payment if one was received. Save a Draft for later or confirm the reservation if you have permission.",
      "Drafts do not hold a vehicle. Confirmation rechecks availability and reserves the chosen time. Amend confirmed dates through the dedicated action so the system can check the new window.",
      "At pickup, open Active Rentals and complete Handover. A successful handover converts the confirmed booking to a rental."
    ]
  ],
  "/active-rental-management/manage": [
    "Rental handover and active rentals",
    "Hand over a vehicle against an eligible confirmed booking and review rentals already on the road.",
    [
      "Open a new handover and pick the confirmed booking. You can record pickup up to 30 minutes before the reservation starts. Check the permitted times shown on the form.",
      "Verify the driver and documents. Record the pickup time, odometer, fuel, condition and evidence as required.",
      "Review the agreement and any security deposit before saving. A successful handover activates the rental and converts the booking.",
      "When the vehicle comes back, use Returns to capture and settle its condition and charges."
    ]
  ],
  "/return-management/manage": [
    "Vehicle returns",
    "Record the vehicle’s return and review the final charges before issuing its invoice.",
    [
      "Choose the active rental and enter the actual return time, ending odometer, fuel level and condition. Record damage and attach evidence when needed.",
      "Save a draft to finish later or select Pending Review. Review the calculated mileage, late, fuel and damage charges and any deposit deduction.",
      "Authorised reviewers check the saved calculation and approve applicable damage, deposit deductions and vehicle release. Finalising completes the rental and issues the invoice automatically.",
      "Use Payments for any outstanding invoice payment and Deposit Refunds for an authorised refund of remaining security funds."
    ]
  ],
  "/register-vehicle-management/manage": [
    "Vehicles",
    "Manage the fleet and its operational readiness.",
    [
      "Search by registration or open a vehicle record to review its details.",
      "When adding a vehicle, choose the brand and model first, then verify the populated specifications and registration details.",
      "A vehicle marked Available may still be reserved or blocked for the dates you want. Use the booking vehicle search to check a specific date range."
    ]
  ],
  "/customer-management/manage": [
    "Customers",
    "Keep customer details and supporting documents ready for future bookings.",
    [
      "Search for an existing customer before creating a new record.",
      "Enter the customer’s details and review identification or licence information when required.",
      "Choose the customer’s existing record when creating a booking."
    ]
  ],
  "/rental-package-management/manage": [
    "Rental packages",
    "Set standard pricing and rental terms for eligible vehicles.",
    [
      "Review existing packages before adding another. Set the applicable vehicle, billing unit, pricing and included distance as required.",
      "Use the booking quote to verify the package fits the selected vehicle and rental period.",
      "Confirmed bookings preserve their agreed pricing."
    ]
  ],
  "/invoice-management/manage": [
    "Invoices",
    "Review issued charges and the amounts still owed.",
    [
      "Open an invoice to see its original rental charges, booking advance, later payments and any deposit applied.",
      "Use the period or payment-status filter to find unpaid, partially paid or settled invoices.",
      "Use the available print or download action for a copy. Authorised staff record new receipts from Payments."
    ]
  ],
  "/payment-management/manage": [
    "Payments",
    "Review rental receipts and record additional invoice payments.",
    [
      "For a new receipt, select the correct invoice and confirm the remaining balance.",
      "Enter the amount actually received, payment date, method and reference. Save once and check the updated invoice balance.",
      "Security deposit refunds are handled in Deposit Refunds."
    ]
  ],
  "/deposit-refund-management/manage": [
    "Deposit refunds",
    "Return remaining security funds following authorised settlement.",
    [
      "Open the invoice and check the available refundable amount after prior deductions or refunds.",
      "Enter the amount, method, reference and reason, then record the authorised refund.",
      "Refunds require a separate action after vehicle return."
    ]
  ],
  "/reports": [
    "Reports",
    "Review operational or financial records for a selected period.",
    [
      "Select a report and set the date range and any relevant vehicle, customer or status filters.",
      "Run the report and check the filters before interpreting its totals. Use the available export or print actions when required.",
      "Report visibility, export options and sensitive fields depend on your permissions."
    ]
  ],
  "/vehicle-document-management/manage": [
    "Vehicle documents",
    "Track document expiry and retain earlier versions.",
    [
      "Filter the register to find expired or expiring documents.",
      "Open the current document and choose Renew when replacing it. Enter the new dates and upload the new file.",
      "Use the authorised view or download action to inspect saved documents."
    ]
  ],
  "/maintenance-management/manage": [
    "Maintenance",
    "Schedule and track work that affects vehicle availability.",
    [
      "Select the vehicle, enter the planned service dates and save the schedule.",
      "Use the status actions to start, cancel or complete the work when authorised.",
      "Review the vehicle’s condition before approving its release to Available."
    ]
  ],
  "/user-management/manage": [
    "Users",
    "Maintain user accounts within your assigned authority.",
    [
      "Find an existing account before creating one. Review the linked staff member, role and account type.",
      "Use the status control to activate or deactivate an eligible account. Deactivation preserves its past business activity.",
      "Use Permissions to review or adjust delegated access if that module is assigned to you."
    ]
  ],
  "/permission-management/manage": [
    "Permissions",
    "Review and assign the actions a user is allowed to perform.",
    [
      "Select a target account you manage.",
      "Review the current grants, apply the required changes and record the reason.",
      "Grant only the actions needed for the person’s role."
    ]
  ],
  "/role-management/manage": [
    "Roles and access",
    "Maintain the role templates used across the workspace.",
    [
      "Open a role to review its details and assigned business access.",
      "Save changes with care because shared role templates can affect more than one account."
    ]
  ],
  "/settings": [
    "Settings",
    "Personalise the appearance and workspace tools.",
    [
      "Use the settings categories to adjust theme, navigation, display and motion.",
      "Open Floating Tools to turn the Calculator or AI Chatbot on or off. Drag either launcher to reposition it, or reset their positions here.",
      "The AI Agent launcher will become available when a connected agent is ready."
    ]
  ],
  "/ai/chatbot": [
    "AI Chatbot",
    "Ask the IntelliRide Assistant about rental workflows.",
    [
      "Type a question or choose an example. Press Enter to send or Shift+Enter for a new line.",
      "Check advice against your saved records and company policy. Keep passwords and private customer details out of chat.",
      "Start a new chat to clear the current session."
    ]
  ],
  "/ai/agent": [
    "AI Agent",
    "Ask business questions and work with current IntelliRide records.",
    [
      "Name what to measure and how to group it, such as collected payments by transmission and payment method.",
      "Add the period in ordinary words. Open Rental history on a report row to see the matching rentals.",
      "Use Download CSV to save the report. Conversation history keeps earlier reports so you can reopen them.",
      "When creating a record, review the details and confirm or cancel. Your account permissions determine which operations are available."
    ]
  ],
  "/messages": [
    "Messages",
    "Send private messages to authorised IntelliRide accounts.",
    [
      "Use New conversation to choose an authorised contact, or search existing conversations.",
      "Press Enter to send or Shift+Enter for a new line. Use Load older messages to review history.",
      "The open conversation refreshes while the tab is visible. Opening a conversation marks messages it has loaded as read."
    ]
  ],
  "/notifications": [
    "Notifications",
    "See message alerts and open their conversations.",
    [
      "Choose a notification to go to its conversation, or use its check button to mark the alert as read.",
      "Mark all as read clears the notification count. Conversation unread counts update when messages are viewed."
    ]
  ],
  "/company-settings": [
    "Company settings",
    "Maintain company details and branding used across the workspace.",
    [
      "Review business details, branding and invoice information before saving changes.",
      "Confirm document previews reflect the correct details before sharing them."
    ]
  ],
  "/my-profile": [
    "My profile",
    "Review your own account details.",
    [
      "Use the available profile actions to update your photo or change your password."
    ]
  ],
  "/branch-management/manage": [
    "Branch settings",
    "Maintain the installation’s configured branch.",
    [
      "Review the saved address and branch details. Edit the configured branch when business information changes."
    ]
  ],
  "/staff-management/manage": [
    "Staff",
    "Maintain employee records used by the workspace.",
    [
      "Search for the employee before creating a record. Confirm their branch, department and designation before saving."
    ]
  ],
  "/department-management/manage": [
    "Departments",
    "Maintain the departments used on staff records.",
    [
      "Search for an existing department before adding a new one. Review staff assignments before deactivation."
    ]
  ],
  "/designation-management/manage": [
    "Designations",
    "Maintain the job titles used on staff records.",
    [
      "Search for an existing job title before adding another. Review linked staff before changing the title."
    ]
  ],
  "/vehicle-category-management/manage": [
    "Vehicle categories",
    "Manage options used in the vehicle register.",
    [
      "Search before adding a category. Use consistent names so staff can recognise them when choosing a vehicle model."
    ]
  ],
  "/vehicle-brand-management/manage": [
    "Vehicle brands",
    "Manage options used in the vehicle register.",
    [
      "Use the official brand name and check existing entries before adding or updating a logo."
    ]
  ],
  "/vehicle-model-management/manage": [
    "Vehicle models",
    "Manage options used in the vehicle register.",
    [
      "Choose the brand and category, then verify the default specifications used when registering a vehicle."
    ]
  ],
  "/fuel-type-management/manage": [
    "Fuel types",
    "Manage options used in the vehicle register.",
    [
      "Review current fuel types before adding one. Use names staff can recognise during vehicle registration."
    ]
  ],
  "/transmission-type-management/manage": [
    "Transmission types",
    "Manage options used in the vehicle register.",
    [
      "Review current options and use the same terminology the fleet team uses."
    ]
  ],
  "/vehicle-feature-management/manage": [
    "Vehicle features",
    "Manage options used in the vehicle register.",
    [
      "Use a clear feature name that staff can recognise when registering or reviewing a vehicle."
    ]
  ]
};
