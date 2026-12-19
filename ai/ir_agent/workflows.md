## Custom analytical reports
Describe what to measure, what to group by and the period. For example, ask for collections by transmission and payment method, customers ranked by rental counts, or a month comparison for issued revenue. A report can be built from permitted live metrics even when there is no dedicated report page. A customer or vehicle report row can open its rental history. Refundable deposits held are separate from collected rental cash and recognised invoice revenue.

## Master records
Create a fuel type, transmission type, vehicle feature or vehicle category by naming the record and optionally supplying a description. Review the form and explicitly confirm creation. Vehicle model, vehicle registration and rental package creation use their full existing forms. Vehicle colour is part of vehicle registration.

## Dates and report filters
Tell the Agent a business period such as yesterday, next Monday or last month. Reports use Asia/Colombo calendar dates. For a custom range choose From date and To date in the conversation. Availability and draft bookings need both the pickup and the expected return time. Use the on-screen date and time fields to supply details that you have not mentioned yet.

## First booking for a new team member
Choose an existing active customer or register the person first. Choose the pickup date and time and then the expected return. The Agent checks what vehicles are available for the whole period. Choose one, pick an active package for that vehicle, then review the rental total and separate refundable deposit. Saving through the Agent creates a draft. Confirm a booking through Booking Management when you are ready to reserve the vehicle.

## Rental status and customer lookup
Ask who has a vehicle by registration or by its brand and model. When several records match, choose the correct registration. An active rental has a handover record and has not been completed. A confirmed booking reserves a vehicle for its own period. An expected return becomes overdue once its Colombo time has passed and the rental is still active.

## IntelliRide overview
The signed-in workspace covers the fleet directory, customer register, rentals, billing, reporting and staff collaboration. Use the public website for product information. Operational records and financial information are available through authenticated workspace modules and permission-scoped live tools.

## Fleet configuration
Create a vehicle brand with its name, optional country, active status and optional logo. Brand names must be unique. A vehicle model links to an existing brand, fuel type and transmission. Categories, fuel types, transmissions and features are maintained in their own lookup screens. Register a vehicle in the fleet register and select its linked brand, model, category and branch. Use the original registration form for vehicle photos and related details.

## Rental packages
A rental package belongs to a vehicle. The same vehicle cannot have two packages with the same name. The package form shows the configured rate, duration or mileage rules, applicable charges and security deposit. An existing booking keeps its saved pricing snapshot when a package changes.

## Fleet availability and maintenance
Availability for a booking uses both pickup and expected return times. The selector checks vehicle status, overlapping confirmed bookings and maintenance or other unavailability. A completed rental stops blocking the original reservation. A currently available vehicle may be reserved for a later period. Review a vehicle’s documents and its maintenance history from fleet operations.

## Returns, invoices and payments
Record actual return time, final odometer, fuel and condition. Review additional charges and finalise the return to generate the invoice. Record an approved payment against the invoice with its actual amount and payment date. Invoice status and outstanding balance depend on authorised collections. Security deposit movements are accounted for separately.

## Dashboard and reporting
The dashboard summarises current operational and financial measures. Use its date and branch filters when comparing periods. The Reports module provides booking and rental history, utilisation, financial activity, outstanding invoices, cancellations and fleet-related reports where permitted. Receipts and recognised revenue are separate amounts. Use the finance module or an authorised financial report when reconciling them.

## User access and collaboration
Users and roles are managed by authorised administrators. Feature visibility and backend permissions depend on account status and assigned grants. Internal messages are private to participants. Use the bell for your notifications and Settings for your preferences, including floating tools. The Agent can explain these screens. Use the normal workspace for user administration, messaging and settings changes.

## Customer registration
CustomerController requires customer type, full name, mobile number and status. Tourist customers also need country. Mobile numbers contain 7–15 digits. The agent prepares an Active customer and shows the exact values for confirmation. Identity documents stay in customer management.

## Bookings and availability
BookingController checks availability for the pickup and return window. A draft leaves the vehicle open. Confirmation verifies the slot and reserves the vehicle. Confirmed bookings use the dedicated date-amendment workflow. A quote uses a price snapshot from the selected rental package.

## Rental handover and return
RentalController accepts actual pickup within the permitted window starting 30 minutes before scheduled pickup. Actual pickup must be before expected return and at or before current Colombo time. Handover activates the rental. Return review verifies odometer and condition and calculates additional charges. Finalising the return issues the invoice automatically.

## Billing and security deposits
ReportService and DashboardAnalyticsService distinguish recognised invoice revenue, rental collections and security deposits. Booking advances are credited once. Deposit deductions and refunds require authorised actions. Vehicle release is independent of invoice payment.

## Reports and permissions
The agent uses the signed-in user's permissions for each query. Financial reports require the appropriate finance grant. Agent CSV output carries the report filters and rechecks access. Local business dates use Asia/Colombo and amounts are denominated in LKR.
