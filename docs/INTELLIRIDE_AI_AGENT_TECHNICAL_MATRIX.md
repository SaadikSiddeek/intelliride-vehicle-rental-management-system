# IntelliRide Agent technical capability matrix

The application routes, permission catalog, controller validators, data model and dashboard/report calculations define which operations are available. The Agent exposes explicit adapters and a read-only semantic reporting layer.

## Module inventory and current Agent access

| Module | Normal application | Agent read and reporting | Agent write and requirements |
| --- | --- | --- | --- |
| Dashboard | Operational overview and activity windows | Existing workflow guidance and equivalent supported measures in separate reports | View only |
| Customer register | List, search, create, edit; protected identity documents | Counts, customer/status/type/registration-day groupings, plus customer links in rentals, bookings and financial activity; customers.view | Inline create through normal customer validation, confirmation required. Existing edits remain in Customers. |
| Vehicle register | Create/edit vehicles, photos, status, maintenance and documents | Registration, availability, brand/model/category/fuel/transmission, current renter and lifetime rental counts; vehicles.view plus permissions for dimensions | Existing vehicle form handoff. The registration colour is a field on a vehicle. |
| Brands | Create/edit brand and logo | Brand lookups and authorised analytic group/filter; brands.view | Existing inline name/country/status and confirmation; brands.create. Logo and edits use the full form. |
| Vehicle model | Brand-linked models, fuel and transmission | Model lookups and analytic group/filter; models.view | Existing form handoff for creation. Normal form retains related selections. |
| Fuel, transmission, feature, category | Lookup records with name, description and active status | Fuel, transmission and category group/filter; feature usage analytics require a separate many-to-many measure | Registry-driven inline creation. Uses fuel_types.create, transmissions.create, vehicle_features.create, categories.create respectively. Normal validators handle length, duplicate name and boolean status. Confirmation required. |
| Rental packages | Vehicle-linked packages with billing, usage limits, deposit, charges and status | List and aggregate across linked booking/rental/invoice/payment records; rental_packages.view | Existing form handoff; normal price and vehicle validation. |
| Bookings | Draft, quote, confirm, amend, cancel and no-show | Booking counts by scheduled pickup, status and permitted dimensions | Guided draft uses bookings.view and bookings.create, quote confirmation and availability recheck. Status changes use the existing page. |
| Handover, rentals, returns | Activate handover, inspect, approve return and release | Current and overdue rentals, returned and pickup dates, durations and late returns. Finalised return metrics require returns.view. | Handover and return actions remain in their dedicated screens. |
| Invoice and finance | Issued invoices, ledger receipts and deposits | Invoice amounts, tax-exclusive recognised revenue, additional charges, current outstanding balances. Uses reports.finance and invoice permission where relevant. | Recording or refunding money uses existing Finance screens. |
| Payments | Booking advances and invoice receipts | Receipt count, amounts and averages, grouped by actual paid date, method and permitted dimensions; payments.view + reports.finance | Current read-only reporting. |
| Fleet maintenance and legal documents | Schedule/complete maintenance; manage and download vehicle documents | Availability respects unavailability; guide explains normal screens. Dedicated document and maintenance analysis is outside the registered catalogue. | Normal operational pages. |
| Configuration and access | Staff, departments, designations, roles, branch, business profile, permissions | Guide covers responsibilities; administration tables are outside the data catalog | Normal admin pages. |
| Messaging, notifications, settings | Private workspace conversations, preferences and alerts | Guide explains use | Normal screens preserve owner scope. |

## Analytical datasets and execution

All datasets require reports.view. Additional permissions are applied to the selected dataset, dimensions and measures. Changing permissions also affects older saved reports.

| Dataset | Grain and selected measures |
| --- | --- |
| Customers | One customer. Count, type/status and Colombo registration dates. |
| Fleet | One registered vehicle. Fleet count and lifetime rental count, including zero. |
| Bookings | One booking. Count with pickup day, month, weekday and status. |
| Rentals | One actual rental. Counts, distinct vehicles and brands, overdue and late counts, first/latest pickup, and min/max/average/total actual hours from finalised returns. |
| Invoices | One issued invoice. Recognised revenue, invoice total, outstanding, additional charges, average revenue and invoiced rental count. Balances subtract pre-aggregated receipts and applied deposits once. |
| Receipts | One advance or invoice receipt event. Count, sum and average by actual payment date; joins through booking to permitted customer/vehicle/package dimensions. |

The planner supplies dataset, dimensions, measures, typed bound filters, date range, optional ranking cutoff and sort. Laravel maps keys to fixed SQL expressions. Joins, identifiers, functions and operators come from code. It groups and paginates in the database. SQLite is used for isolated regression tests. MySQL/MariaDB apply a five-second session statement limit during the query, restored afterward. Report downloads recheck access. An owner-bound encrypted reference connects the rental-history action to the chosen customer or vehicle. Query execution logs record the actor and measure keys.

## Register a new capability

- For a read dimension or measure, add its label, reviewed expression, grain and permission in [AgentAnalyticsCatalog.php](../backend-api/app/Services/AgentAnalyticsCatalog.php). Use established financial definitions, and review join cardinality before combining facts.
- For a master form, add the business name, permission, field metadata and explicit controller adapter in [AgentActionRegistry.php](../backend-api/app/Services/AgentActionRegistry.php). Share the normal application validator at preparation and retain the existing controller on confirmation. The common form renderer and action lifecycle handle the registered fields.
- Add tests for legitimate requests, forbidden fields or grants, duplicate confirmation and the actual saved business record. Use isolated fixtures for write testing.

## Coverage and limitations

Cross-grain metrics can be requested as distinct reports. The engine does not yet combine rental counts and current invoice balances into a single cohort or execute multi-operation write chains. Lookups and permissions vary by account. The model can request clarification when it cannot form a supported plan, and advanced analysis remains bounded to the dimensions and measures in the catalog.
