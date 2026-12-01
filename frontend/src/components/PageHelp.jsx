import { Dialog } from "@base-ui/react/dialog";
import { CircleHelp, X } from "lucide-react";
import { useLocation } from "react-router-dom";
import { Button } from "./ui/button";
import { formGuides, pageGuides } from "./page-guides";
import "./page-help.css";

export default function PageHelp({ formTitle }) {
  const { pathname } = useLocation();
  const guide = formGuides[formTitle] ?? pageGuides[pathname.startsWith("/reports/") ? "/reports" : pathname];
  if (!guide) return null;
  const [title, description, steps] = guide;
  return (
    <Dialog.Root>
      <Dialog.Trigger render={<Button className="page-help-trigger" type="button" size="icon" variant="ghost" title={formTitle ? "How to use this form" : "How to use this page"} aria-label={formTitle ? "How to use this form" : "How to use this page"}><CircleHelp size={17} /></Button>} />
      <Dialog.Portal>
        <Dialog.Backdrop className="dialog-backdrop page-help-backdrop" />
        <Dialog.Popup className="search-dialog page-help-dialog">
          <div className="search-dialog-header">
            <Dialog.Title>{formTitle || title}</Dialog.Title>
            <Dialog.Close render={<Button type="button" variant="ghost" size="icon" title="Close help" aria-label="Close help"><X size={17} /></Button>} />
          </div>
          <Dialog.Description className="muted">{description}</Dialog.Description>
          <h3>How to get started</h3>
          <ol>{steps.map(step => <li key={step}>{step}</li>)}</ol>
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
