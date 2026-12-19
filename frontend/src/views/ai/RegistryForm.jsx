import { Button } from "@/components/ui/button";
import { Input, NativeSelect, Textarea } from "@/components/ui/input";

export default function RegistryForm({ form, agent }) {
  const { schema, fields } = form;
  return <form className="agent-customer" aria-label={"New " + schema.title.toLowerCase()} onSubmit={event => {
    event.preventDefault();
    void agent.prepare(Object.fromEntries(new FormData(event.currentTarget)));
  }}>
    <h3>New {schema.title.toLowerCase()}</h3>
    {schema.fields.map(field => {
      const props = { name: field.name, required: field.required, maxLength: field.maxLength,
        defaultValue: fields[field.name] ?? "", error: agent.fieldErrors[field.name] };
      return <label key={field.name}>{field.label}
        {field.type === "select" ? <NativeSelect {...props}>{field.options.map(option =>
          <option key={option.value} value={option.value}>{option.label}</option>)}</NativeSelect>
        : field.type === "textarea" ? <Textarea {...props} />
        : <Input {...props} type={["text", "number", "email", "tel", "date", "time", "datetime-local"].includes(field.type) ? field.type : "text"} />}
      </label>;
    })}
    <div className="agent-actions">
      <Button type="submit" disabled={agent.busy}>Review {schema.title.toLowerCase()}</Button>
      <Button type="button" variant="ghost" disabled={agent.busy} onClick={() => agent.send("Cancel this action")}>Cancel form</Button>
    </div>
  </form>;
}
