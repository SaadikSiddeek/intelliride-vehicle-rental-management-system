import { useId, useState } from "react";
import { FormProvider, useForm, useWatch } from "react-hook-form";
import { Link } from "react-router-dom";
import { DatePicker } from "@/components/DateInput";
import Select2 from "@/components/Select2";
import { Button } from "@/components/ui/button";
import { Input, Textarea } from "@/components/ui/input";

export default function AgentBookingForm({ form, agent }) {
  const id = useId();
  const fields = form.fields || {};
  const [pickupDate, setPickupDate] = useState(fields.pickup_at?.slice(0, 10) || fields.pickup_date || "");
  const [pickupTime, setPickupTime] = useState(fields.pickup_at?.slice(11, 16) || "");
  const [returned, setReturned] = useState(fields.expected_return_at || "");
  const methods = useForm({ defaultValues: { customer_id: fields.customer_id ?? "", vehicle_id: fields.vehicle_id ?? "", package_id: fields.package_id ?? "" } });
  const vehicle = useWatch({ control: methods.control, name: "vehicle_id" });
  const pickup = pickupDate && pickupTime ? pickupDate + "T" + pickupTime : "";
  const ready = pickup && returned && returned > pickup;
  const errors = agent.fieldErrors || {};
  const resetVehicle = () => { methods.setValue("vehicle_id", ""); methods.setValue("package_id", ""); };
  const vehicleEndpoint = "/booking_vehicle_filter?" + new URLSearchParams({ pickup_at: pickup, expected_return_at: returned });
  const label = (key, text) => <label htmlFor={id + key}>{text}</label>;
  const error = key => errors[key] && <p role="alert" className="field-error">{errors[key]}</p>;

  return <FormProvider {...methods}><form className="agent-customer agent-booking-form" aria-label="New draft booking" onSubmit={event => {
    event.preventDefault();
    const values = methods.getValues();
    const notes = new FormData(event.currentTarget).get("notes");
    void agent.prepare({ ...values, pickup_at: pickup || null, expected_return_at: returned || null, notes });
  }}>
    <h3>New draft booking</h3>
    <p className="agent-note">Choose the customer and schedule first. Available vehicles and rental packages will appear as you go. Times are in Sri Lanka time.</p>
    <div>{label("customer", "Customer")}<Select2 name="customer_id" inputId={id + "customer"} endpoint="/customer_filter" placeholder="Search for an active customer" />{error("customer_id")}</div>
    <div className="agent-field-grid">
      <div>{label("pickup-date", "Pickup date")}<DatePicker id={id + "pickup-date"} value={pickupDate} onValueChange={value => { setPickupDate(value); resetVehicle(); }} />{error("pickup_at")}</div>
      <div>{label("pickup-time", "Pickup time")}<Input id={id + "pickup-time"} type="time" value={pickupTime} onChange={event => { setPickupTime(event.target.value); resetVehicle(); }} /></div>
    </div>
    <div>{label("return", "Expected return date and time")}<DatePicker id={id + "return"} type="datetime-local" value={returned} min={pickupDate || undefined} onValueChange={value => { setReturned(value); resetVehicle(); }} />{error("expected_return_at")}</div>
    <div>{label("vehicle", "Available vehicle")}<Select2 name="vehicle_id" inputId={id + "vehicle"} endpoint={vehicleEndpoint} disabled={!ready || agent.busy}
      emptyMessage="No vehicles are available for those dates." onValueChange={() => methods.setValue("package_id", "")} />{error("vehicle_id")}</div>
    <div>{label("package", "Rental package")}<Select2 name="package_id" inputId={id + "package"} endpoint={"/booking_package_filter?" + new URLSearchParams({ vehicle_id: vehicle || "" })}
      disabled={!vehicle || agent.busy} emptyMessage="No active packages for this vehicle." />{error("package_id")}</div>
    <label>Notes (optional)<Textarea name="notes" maxLength={2000} defaultValue={fields.notes} /></label>
    <div className="agent-actions"><Button type="submit" disabled={agent.busy}>Review draft booking</Button>
      <Button type="button" variant="ghost" disabled={agent.busy} onClick={() => agent.send("Cancel this action")}>Cancel form</Button></div>
    <Link to="/booking-management/manage" state={{ agentCreate: true }} className="agent-workflow">Create a booking in the full form</Link>
  </form></FormProvider>;
}
