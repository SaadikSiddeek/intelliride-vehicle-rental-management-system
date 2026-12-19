import { useId, useState } from "react";
import { FormProvider, useForm } from "react-hook-form";
import Select2 from "@/components/Select2";
import { Button } from "@/components/ui/button";
import { Input, NativeSelect } from "@/components/ui/input";

const shortcuts = [["", "Custom date range"], ["today", "Today"], ["yesterday", "Yesterday"], ["last_7", "Last 7 days"],
  ["this_month", "This month"], ["previous_month", "Last month"]];
const bookingStatuses = ["Draft", "Confirmed", "Converted to Rental", "Cancelled", "No-show"];

export default function AgentReportInputs({ card, agent }) {
  const { filter } = card;
  const id = useId();
  const methods = useForm();
  const [tool, setTool] = useState(filter.tool || "");
  const [period, setPeriod] = useState("");
  const [dates, setDates] = useState(filter.fields || {});
  const [vehicle, setVehicle] = useState("");
  const errors = agent.errorCard === card.id ? agent.fieldErrors : {};
  const field = (name, label, type) => <label htmlFor={id + name}>{label}<Input id={id + name}
    type={type} aria-required="true" aria-label={label} error={errors[name]} value={dates[name] ?? ""}
    onValueChange={value => setDates(current => ({ ...current, [name]: value }))} /></label>;
  return <FormProvider {...methods}><form className="agent-customer agent-report-inputs" aria-label={filter.title} onSubmit={event => {
    event.preventDefault();
    const fields = Object.fromEntries(new FormData(event.currentTarget));
    if (filter.kind === "range") {
      fields.tool = tool;
      if (period) fields.timeframe = period;
      else Object.assign(fields, dates);
      const entities = methods.getValues();
      for (const key of ["customer_id", "vehicle_id"]) if (entities[key]) fields[key] = entities[key];
    }
    if (filter.kind === "window") Object.assign(fields, dates);
    if (filter.kind === "vehicle" && filter.options.length) fields.vehicle_id = vehicle;
    void agent.applyFilters(card.id, fields);
  }}>
    <h3>{filter.title}</h3>
    {filter.kind === "window" && <div className="agent-field-grid">
      {field("pickup", "Pickup date and time", "datetime-local")}
      {field("return_at", "Expected return date and time", "datetime-local")}
    </div>}
    {filter.kind === "range" && <>
      {!filter.tool && <label>Report<NativeSelect value={tool} error={errors.tool} onChange={event => { setTool(event.target.value); setPeriod(""); methods.reset(); }}>
        <option value="">Choose a report</option>{Object.entries(filter.reports).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
      </NativeSelect></label>}
      <label>Date period<NativeSelect value={period} onChange={event => setPeriod(event.target.value)}>
        {(tool === "customers" || tool === "active_rentals" ? [...shortcuts, ["any", "All record dates"]] : shortcuts).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
      </NativeSelect></label>
      {!period && <div className="agent-field-grid">
        {field("from_date", "From date", "date")}{field("to_date", "To date", "date")}
      </div>}
      {tool === "bookings" && <label>Booking status<NativeSelect name="booking_status">
        <option value="">Any status</option>{bookingStatuses.map(status => <option key={status}>{status}</option>)}
      </NativeSelect></label>}
      {tool === "payments" && <label>Payment method<NativeSelect name="payment_method">
        <option value="">Any payment method</option><option value="cash">Cash</option><option value="bank_transfer">Bank transfer</option><option value="card">Card</option>
      </NativeSelect></label>}
      {filter.vehicle_search && ["active_rentals","bookings","completed_rentals","payments","revenue","outstanding_invoices","utilisation"].includes(tool) &&
        <div><label htmlFor={id + "vehicle"}>Vehicle (optional)</label><Select2 name="vehicle_id" inputId={id + "vehicle"} endpoint="/rental_package_vehicles" placeholder="Search registration, brand, or model" /></div>}
      {tool === "customers" && <label>Customer status<NativeSelect name="customer_status">
        <option value="">Any status</option><option>Active</option><option>Inactive</option>
      </NativeSelect></label>}
      {filter.customer_search && ["active_rentals","bookings","completed_rentals","payments","revenue","outstanding_invoices"].includes(tool) &&
        <div><label htmlFor={id + "customer"}>Customer (optional)</label><Select2 name="customer_id" inputId={id + "customer"} endpoint="/customer_filter" placeholder="Search by name" /></div>}
    </>}
    {filter.kind === "vehicle" && (filter.options.length ?
      <label>Vehicle<NativeSelect value={vehicle} required onChange={event => setVehicle(event.target.value)}>
        <option value="">Choose a vehicle</option>{filter.options.map(option =>
          <option key={option.vehicle_id} value={option.vehicle_id}>{option.label}</option>)}
      </NativeSelect></label> : <label>Registration, brand, or model<Input name="search" required maxLength={100} error={errors.search}/></label>)}
    <div className="agent-actions"><Button type="submit" disabled={agent.busy || (filter.kind === "range" && Object.keys(filter.reports).length === 0)}>
      {filter.kind === "range" ? "Generate report" : filter.kind === "window" ? "Check availability" : "Find vehicle"}
    </Button></div>
  </form></FormProvider>;
}
