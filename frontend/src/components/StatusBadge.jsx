import { createElement } from "react";
import { statusIconAttributes, statusPresentation } from "@/lib/status-presentation";
import { Badge } from "./ui/badge";

export default function StatusBadge({ value, size = "sm" }) {
  const { label, icon, tone } = statusPresentation(value);
  return (
    <Badge tone={tone} className={size === "md" ? "status-md" : undefined}>
      <svg {...statusIconAttributes}>{icon.map(([tag, props]) => createElement(tag, props))}</svg>
      {label}
    </Badge>
  );
}
