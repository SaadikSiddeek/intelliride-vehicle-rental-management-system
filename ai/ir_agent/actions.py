"""Find eligible form schemas from the workspace registry."""
import json
import re

from pydantic import BaseModel, ConfigDict

from .schemas import Plan


class ActionDraft(BaseModel):
    model_config = ConfigDict(extra="forbid")
    capability: str | None
    proposed_name: str | None


def plan_action(ollama, request, allow_model=True):
    catalog = request.action_catalog
    if "registry_form" not in request.tools or not catalog:
        return None
    match = re.fullmatch(
        r"\s*(?:(?:please|actually|could you|can you|i want to)\s*[, ]+)*(?:create|add|record|set up|define|register)\s+(.+?)[.!?]?\s*",
        request.message, re.I,
    )
    if not match:
        return None
    noun = match[1]
    # Index trusted entity aliases from the catalog, not prompt-specific commands.
    candidates = [
        (len(alias), key, alias, found) for key, definition in catalog.items()
        for alias in definition["aliases"]
        if (found := re.search(r"\b" + re.escape(alias) + r"\b", noun, re.I))
    ]
    if candidates:
        _, key, _, found = max(candidates, key=lambda candidate: candidate[0])
        before, after = noun[:found.start()].strip(), noun[found.end():].strip()
        named = re.match(r"^(?:named|called|labelled|labeled)\s+(.+?)(?:\s+instead)?$", after, re.I)
        name = named[1].strip() if named else re.sub(r"^(?:(?:a|an|new|another)\b\s*)+", "", before, flags=re.I).strip()
        if name.casefold() in {"", "a", "an", "new", "another", "another new"}:
            name = None
        return Plan(tool="registry_form", capability=key, proposed_name=name[:100] if name else None)
    if not allow_model:
        return None
    schema = ActionDraft.model_json_schema()
    schema["properties"]["capability"]["anyOf"][0]["enum"] = list(catalog)
    messages = [
        {"role":"system","content":"Match a user's explicit creation request to one available registry entry. Use null if the subject has no clear match. Copy a record name only if the person explicitly supplied it. This only opens a form."},
        {"role":"user","content":json.dumps({"capabilities":catalog,"request":request.message},ensure_ascii=False)},
    ]
    try:
        result = ollama.request("/api/chat", {"model":ollama.model, "messages":messages, "format":schema,
                                             "stream":False,"options":{"temperature":0,"num_predict":100}}, timeout=22)
        candidate = ActionDraft.model_validate_json(result["message"]["content"])
    except (ValueError,KeyError,TypeError):
        return None
    if candidate.capability in catalog:
        return Plan(tool="registry_form", capability=candidate.capability, proposed_name=candidate.proposed_name)
    return None
