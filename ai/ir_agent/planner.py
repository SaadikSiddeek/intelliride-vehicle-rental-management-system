import json
import re
from datetime import datetime

import httpx

from .actions import plan_action
from .analytics import analytical_request, plan_analysis
from .dates import date_scope
from .intent import CREATION, explicit_plan
from .knowledge import retrieve
from .schemas import Plan

INSTRUCTIONS = """Select one approved IntelliRide tool for the user's request.
Decide the main subject of the current request first. For example, active rentals with customer names means active_rentals, since customers are a column. Reuse the previous report only when the request refers to it. For a new relative date, clear previous from_date and to_date. Choose availability for vehicle availability, even if dates are missing. Set needs_input=window when either date or time is missing. Choose a report tool with needs_input=range for an unspecified report range. For a request whose business subject is unclear, choose clarify. Dates use the supplied Colombo business date. Use YYYY-MM-DD for report dates and YYYY-MM-DDTHH:MM for pickup and return date-times.
Select a read tool, knowledge, export, or clarify. Never use a creation tool from context or guess that a user wants to create something. Never fabricate records. Set search only for an explicit record name or registration, and never copy report wording into search. Revenue means recognised rental revenue; payments means received cash. Brands, vehicle registrations and vehicle models are separate entities.
Use knowledge only for workflow questions. Use the supplied knowledge excerpts and answer in text. Explain the workflow in friendly language. Date-format questions should direct the person to the workspace calendar controls. Use clarify for unsupported requests. No other tool needs text.
Return exactly the requested schema. Approved tools and user text are supplied separately."""

READ_TOOL_GUIDE = {
    "active_rentals": "Current possession, who's using the fleet, upcoming returns and overdue handovers.",
    "availability": "Find a vehicle available over a pickup and return window.",
    "vehicle_lookup": "Look up a vehicle by registration, brand or model. Set search to the vehicle name, not the whole instruction.",
    "bookings": "Booking and reservation records by scheduled pickup and booking status.",
    "payments": "Money received from customers, rental receipts or collections, including booking advances.",
    "revenue": "Recognised earnings based on issued rental invoices. Tax, deposits and collections are separate.",
    "outstanding_invoices": "Invoices with remaining balances. Unpaid and partially paid are distinct filters.",
    "knowledge": "Explain how to use an IntelliRide module or perform an existing workflow.",
}


def report_shortcut(request):
    message = request.message.casefold().replace("’", "'").strip(" .?!")
    previous = request.previous_report or {}
    if "knowledge" in request.tools and re.match(r"^how (?:does|do|can|should)\b", message) and re.search(r"\b(?:work|workflow|process|steps)\b", message):
        return Plan(tool="knowledge")
    if "customer_count" in request.tools and (re.fullmatch(r"how many (?:registered )?customers do we have(?: now)?", message) or re.fullmatch(r"how many customers are registered", message)):
        return Plan(tool="customer_count")
    if re.fullmatch(r"(?:please )?(?:export|download)(?: (?:this|that|it|the|current|report|as|a|to|csv))+", message):
        return Plan(tool="export") if "export" in request.tools else None
    if "availability" in request.tools and re.fullmatch(r"(?:show|check) (?:me )?(?:the )?(?:current vehicle availability|vehicles available (?:right )?now)", message):
        return Plan(tool="availability", timeframe="now")
    if "customers" in request.tools and re.fullmatch(r"(?:show|list) (?:me )?(?:all )?customers", message):
        return Plan(tool="customers")
    if "payments" in request.tools and re.fullmatch(r"(?:show|list) (?:me )?(?:all )?(?:today's payments|payments today)", message):
        return Plan(tool="payments", timeframe="today")
    if "outstanding_invoices" in request.tools and re.fullmatch(r"(?:show|list) (?:me )?(?:all )?(?:unpaid|outstanding) invoices", message):
        return Plan(tool="outstanding_invoices", invoice_status="unpaid" if "unpaid" in message else None)
    if "brands" in request.tools and re.fullmatch(r"(?:show|list) (?:me )?(?:all )?(?:vehicle )?brands", message):
        return Plan(tool="brands")
    if "active_rentals" in request.tools and (re.fullmatch(r"(?:show|list) (?:me )?(?:all )?(?:current )?overdue rentals", message) or (previous.get("tool") == "active_rentals" and re.fullmatch(r"(?:only )?show (?:me )?(?:the )?overdue (?:ones|rentals)", message))):
        return Plan(tool="active_rentals", timeframe="overdue")
    if previous.get("tool") == "active_rentals" and "active_rentals" in request.tools:
        due = re.fullmatch(r"(?:only )?(?:show (?:me )?)?(?:only )?(?:the )?(?:ones |rentals |those )?due (today|tomorrow)", message)
        if due:
            return Plan(tool="active_rentals", timeframe=due[1], search=previous.get("search"))
    if "active_rentals" in request.tools and re.fullmatch(
        r"(?:show|list) (?:me )?(?:all )?(?:current )?active rentals?(?: with customer names and expected return dates)?", message
    ):
        return Plan(tool="active_rentals")
    return None


def financial_entity_search(message):
    quoted = re.search(r'["“]([^"”]{1,100})["”]', message)
    if quoted:
        return quoted[1].strip()
    named = re.search(r"\b(?:for customer|for vehicle|for registration)\s+(.{1,100}?)(?=\s+(?:in|during|on|from|between|this|last|today|yesterday)\b|[.!?]*$)", message, re.I)
    return named[1].strip(" .?!") if named else None


def read_intent(request):
    message = request.message.casefold().replace("’", "'").strip(" .?!")
    allowed = set(request.tools)
    previous = request.previous_report or {}
    # Resolve business terms and explicit filters independently of the model.
    if re.search(r"\b(?:date format|date picker|how (?:do|should|can) i (?:give|enter|provide|select|type).*\b(?:date|time))\b", message):
        return Plan(tool="clarify", text="Choose the date using the calendar. For a pickup or return, also choose the time. Bookings and reports use Sri Lanka time. Tell me which report or availability check you need and I’ll open the right fields.")
    if re.search(r"\b(?:don't understand|new (?:here|to intelliride)|getting started)\b", message):
        return Plan(tool="clarify", text="Start by telling me what you want to do. I can help you find your rentals, check vehicle availability, prepare a customer or booking, and generate reports. For example, ask “Who has our vehicles?” or “Create a booking for tomorrow.”")
    holder = re.match(r"(?:who (?:currently )?has|who is renting)\s+(.+)", message)
    if holder:
        subject = re.sub(r"^(?:the |our |a )", "", holder[1])
        if subject in {"vehicles", "rented vehicles", "each rented vehicle", "cars", "our vehicles"} and "active_rentals" in allowed:
            return Plan(tool="active_rentals")
        if "vehicle_lookup" in allowed:
            return Plan(tool="vehicle_lookup", search=subject[:100])
    scope = date_scope(message, request.business_date)
    if "active_rentals" in allowed and re.search(r"\b(?:active rentals?|currently rented|rentals? due|vehicles? (?:due|returning))\b", message):
        keep_search = previous.get("search") if previous.get("tool") == "active_rentals" and message.startswith(("only", "filter")) else None
        return Plan(tool="active_rentals", search=keep_search, **scope)
    if "availability" in allowed and re.search(r"\bavailab(?:le|ility)\b", message) and not re.search(r"\bhow (?:do|does|is)\b", message):
        if not scope and not re.search(r"\b(?:pickup|return|between|from|on|for)\b", message):
            return Plan(tool="availability", timeframe="now")
        times = list(re.finditer(r"\b\d{4}-\d{2}-\d{2}[t ]\d{2}:\d{2}\b", message))
        values = {}
        for index, match in enumerate(times[:2]):
            value = match[0].replace("t", "T").replace(" ", "T")
            try:
                datetime.fromisoformat(value)
            except ValueError:
                continue
            prefix = message[:match.start()]
            is_return = index == 1 or prefix.rfind("return") > prefix.rfind("pickup")
            values["return_at" if is_return else "pickup"] = value
        if "pickup" in values and "return_at" in values and values["return_at"] > values["pickup"]:
            return Plan(tool="availability", **values)
        if "pickup" in values and "return_at" in values:
            values.pop("return_at")
        return Plan(tool="availability", needs_input="window", **values)
    if "vehicle_count" in allowed and re.search(r"\b(?:how many|count|number of)\b.*\bvehicles?\b", message):
        return Plan(tool="vehicle_count")
    if "customers" in allowed and re.search(r"\b(?:active customers?|registered customers?)\b", message) and not re.search(r"\b(?:how many|count)\b", message):
        return Plan(tool="customers", customer_status="Active" if "active" in message else None, **scope)
    if "models" in allowed and re.fullmatch(r"(?:show|list) (?:me )?(?:all )?(?:vehicle )?models", message):
        return Plan(tool="models")
    if "bookings" in allowed and re.search(r"\bbookings?\b", message) and (scope or "confirmed" in message):
        return Plan(tool="bookings", booking_status="Confirmed" if "confirmed" in message else None, **scope)
    if "payments" in allowed and re.search(r"\b(?:payments?|collections?|collected)\b", message) and scope:
        method = next((name for phrase, name in [("bank transfer", "bank_transfer"), ("card", "card"), ("cash", "cash")] if phrase in message), None)
        return Plan(tool="payments", payment_method=method, search=financial_entity_search(request.message), **scope)
    if "revenue" in allowed and re.search(r"\b(?:revenue|financial report)\b", message) and scope:
        return Plan(tool="revenue", search=financial_entity_search(request.message), **scope)
    if scope.get("needs_input") == "range" and re.search(r"\breport\b", message):
        tool = previous.get("tool")
        if tool in allowed and tool not in {"availability", "vehicle_lookup", "brands", "models", "packages", "vehicles", "vehicle_count"}:
            return Plan(tool=tool, needs_input="range")
        return Plan(tool="report_picker", needs_input="report")
    return None


def plan(ollama, request):
    shortcut = explicit_plan(request)
    if shortcut is None or shortcut.tool == "clarify":
        shortcut = plan_action(ollama, request) or shortcut
    if shortcut is None and analytical_request(request):
        return plan_analysis(ollama, request)
    shortcut = shortcut or report_shortcut(request) or read_intent(request)
    if shortcut is not None:
        return answer_knowledge(ollama, request.message) if shortcut.tool == "knowledge" else shortcut
    # Retrieve approved static material only when the model selects a knowledge request.
    data = request.model_dump(exclude={"analytics_catalog", "action_catalog"})
    blocked = {*CREATION.values(), "capabilities", "cancel", "booking_form", "report_picker", "analysis", "registry_form"}
    data["tools"] = [tool for tool in request.tools if tool not in blocked]
    schema = Plan.model_json_schema()
    for field in ("brand_name", "full_name", "mobile", "country", "customer_type", "pickup_date", "analysis", "capability", "proposed_name"):
        schema["properties"].pop(field, None)
    schema.pop("$defs", None)
    schema["properties"]["tool"]["enum"] = list(dict.fromkeys([*data["tools"], "clarify"]))
    guide = {tool: READ_TOOL_GUIDE[tool] for tool in data["tools"] if tool in READ_TOOL_GUIDE}
    messages = [{"role": "system", "content": INSTRUCTIONS + "\nTool definitions: " + json.dumps(guide)},
                {"role": "user", "content": json.dumps(data, ensure_ascii=False)}]

    def invoke():
        result = ollama.request("/api/chat", {"model": ollama.model, "messages": messages, "format": schema,
                                             "stream": False, "options": {"temperature": 0, "num_predict": 360}})
        selected = Plan.model_validate_json(result["message"]["content"])
        if selected.tool not in data["tools"]:
            return Plan(tool="clarify", text="This request is outside the tools available to your account.")
        return selected

    try:
        selected = invoke()
    except (ValueError, KeyError, TypeError):
        selected = invoke()
    scope = date_scope(request.message, request.business_date)
    if selected.tool in {"customers", "customer_count", "active_rentals", "bookings", "completed_rentals", "payments", "revenue", "outstanding_invoices", "utilisation"} and scope:
        selected = selected.model_copy(update={"needs_input": None, "timeframe": "any", "from_date": None, "to_date": None, **scope})
    if selected.tool in {"payments", "revenue", "outstanding_invoices"}:
        selected = selected.model_copy(update={"search": financial_entity_search(request.message)})
    if selected.tool == "availability":
        return Plan(tool="availability", needs_input="window")
    return answer_knowledge(ollama, request.message) if selected.tool == "knowledge" else selected


def answer_knowledge(ollama, message):
    try:
        excerpts = retrieve(ollama, message)
    except (ImportError, ValueError, RuntimeError, KeyError, httpx.HTTPError):
        excerpts = []
    if not excerpts:
        return Plan(tool="knowledge", text="The workflow knowledge index is unavailable.")
    messages = [
        {"role": "system", "content": "Answer in plain text using only the approved IntelliRide guide excerpts. If the excerpts do not cover the question, ask what task the employee is trying to complete and offer the closest documented workflow. Avoid explaining the guide itself."},
        {"role": "user", "content": json.dumps({"question": message, "guide": excerpts}, ensure_ascii=False)},
    ]
    try:
        answer = ollama.request("/api/chat", {"model": ollama.model, "messages": messages,
                                             "stream": False, "options": {"temperature": 0, "num_ctx": 2048, "num_predict": 180}}, timeout=28)
        text = answer["message"]["content"].strip()[:1800]
        if text:
            return Plan(tool="knowledge", text=text)
    except (httpx.HTTPError, KeyError, TypeError, AttributeError):
        pass
    return Plan(tool="knowledge", text=("From the IntelliRide workflow guide:\n\n" + excerpts[0])[:1800])

