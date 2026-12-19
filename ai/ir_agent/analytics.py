"""Plan analytical reports from the permission-filtered Laravel catalog."""
import json
import re
from datetime import date

from .dates import date_scope
from .schemas import Analysis, AnalysisFilter, AnalysisSort, Plan


def analytical_request(request):
    if "analysis" not in request.tools or not request.analytics_catalog:
        return False
    message = request.message.casefold()
    if request.previous_report and request.previous_report.get("tool") == "analysis":
        if re.match(r"\s*(?:only|filter|break|group|rank|sort|compare|show (?:that|them|those|the first)|what about)\b", message):
            return True
    report_signal = re.search(
        r"\b(?:most|least|highest|lowest|top|bottom|compare|versus|average|total|median|trend|rank|breakdown|break down|group|by|per|never|times|more than|fewer than|distinct|different brands)\b",
        message,
    )
    subject = re.search(r"\b(?:rent\w*|vehicle\w*|brand\w*|model\w*|transmission\w*|fuel|categor\w*|customers?|bookings?|payments?|receipts?|revenue|invoices?|collections?|outstanding)\b", message)
    related_report = re.search(r"\b(?:customers?|vehicles?)\s+(?:(?:who|that)\s+(?:have |has )?(?:rented|booked|paid)|with outstanding)\b", message)
    return bool((report_signal and subject) or related_report)


def period_for(message, business_date):
    text = message.casefold().replace("’", "'")
    if re.search(r"\bthis month\b", text) and re.search(r"\blast month\b", text):
        return {"period": "this_and_last_month", "from_date": None, "to_date": None}
    if re.search(r"\blast (?:six|6) months\b", text):
        return {"period": "last_six_months"}
    if re.search(r"\blast (?:calendar )?year\b", text):
        return {"period": "previous_year"}
    if re.search(r"\ball time\b", text):
        return {"period": None, "from_date": None, "to_date": None}
    scope = date_scope(text, business_date)
    if scope.get("timeframe") in {"today","yesterday","tomorrow","this_week","previous_week","this_month","previous_month","this_year"}:
        return {"period": scope["timeframe"], "from_date": None, "to_date": None}
    return {key: value for key, value in scope.items() if key in {"from_date", "to_date"}}


def check_plan(plan, catalog):
    dataset = catalog.get(plan.dataset)
    if not dataset:
        raise ValueError("Choose an available reporting area.")
    dimensions = set(dataset["dimensions"])
    metrics = set(dataset["metrics"])
    output = set(plan.dimensions) | set(plan.metrics)
    if not set(plan.dimensions) <= dimensions or not set(plan.metrics) <= metrics:
        raise ValueError("Use only measure and grouping keys listed for that reporting area.")
    if plan.sort and plan.sort.field not in output:
        raise ValueError("The sort field must be included in the report.")
    for entry in plan.filters:
        if entry.field not in dimensions | metrics:
            raise ValueError("That filter is unavailable.")
        if entry.field in metrics and entry.field not in output:
            raise ValueError("Include a measure in the output before applying a threshold to it.")
    if not dataset["calendar"] and (plan.period or plan.from_date or plan.to_date):
        raise ValueError("Use an activity dataset for a date-bounded report.")
    if plan.from_date:
        date.fromisoformat(plan.from_date)
    if plan.to_date:
        date.fromisoformat(plan.to_date)
    return plan


# Stable business vocabulary selects a grain and the requested measure. The
# model still composes groupings, record filters, comparisons and rankings.
MEASURE_TERMS = [
    ("outstanding", "invoices", r"\b(?:outstanding|unpaid|amounts? owed|remaining balances?)\b"),
    ("additional_charges", "invoices", r"\b(?:additional|extra) charges?\b"),
    ("revenue", "invoices", r"\b(?:revenue|earnings|earned|income)\b"),
    ("invoiced", "invoices", r"\b(?:invoice totals?|invoiced amounts?)\b"),
    ("payment_count", "receipts", r"\b(?:payment methods?|most frequent payments?|number of payments)\b"),
    ("collected", "receipts", r"\b(?:paid|payments?|collections?|receipts?|collected)\b"),
    ("late_returns", "rentals", r"\b(?:returned late|late returns?)\b"),
    ("overdue_count", "rentals", r"\boverdue\b"),
    ("average_hours", "rentals", r"\baverage\b.*\b(?:duration|hours|days|long)\b"),
    ("max_hours", "rentals", r"\b(?:longest|maximum)\b.*\b(?:duration|rentals?)\b"),
    ("min_hours", "rentals", r"\b(?:shortest|minimum)\b.*\b(?:duration|rentals?)\b"),
    ("distinct_brands", "rentals", r"\b(?:distinct|different|more than one)\b.*\bbrands?\b"),
    ("booking_count", "bookings", r"\b(?:bookings?|reservations?|booked)\b"),
    ("rental_count", "rentals", r"\b(?:rentals?|rented|hire[ds]?)\b"),
]
GROUP_TERMS = {
    "customer": r"customers?|clients?|renters?",
    "vehicle": r"vehicles?|registrations?|cars?",
    "brand": r"(?:vehicle )?brands?|makes?",
    "category": r"(?:vehicle )?categor(?:y|ies)|classifications?",
    "fuel": r"fuel(?: types?)?",
    "transmission": r"transmissions?(?: types?)?|gearbox(?:es)?",
    "model": r"(?:vehicle )?models?",
    "package": r"(?:rental )?packages?",
    "method": r"payment methods?",
    "month": r"months?",
    "day": r"days?|daily",
    "weekday": r"weekdays?|days of the week",
}


def meaning(message, catalog, context):
    text = message.casefold()
    matches = [(metric, source) for metric, source, pattern in MEASURE_TERMS if re.search(pattern, text)]
    if re.search(r"\b(?:never|no previous)\b.*\b(?:rent\w*|hire\w*)\b", text):
        matches.insert(0, ("rental_count", "fleet"))
    if not matches and re.search(r"\b(?:popular|popularity|most used|usage)\b", text):
        matches.append(("rental_count", "rentals"))
    if not matches and context:
        return context.dataset, [], []
    if not matches:
        return None, [], []
    primary, source = matches[0]
    if source not in catalog or primary not in catalog[source]["metrics"]:
        return source, [primary], []
    metrics = list(dict.fromkeys(metric for metric, grain in matches if grain == source and metric in catalog[source]["metrics"]))
    if primary == "payment_count" and not re.search(r"\b(?:frequen\w*|popular|often|number of|how many)\b", text):
        metrics = ["collected"] if "collected" in catalog[source]["metrics"] else metrics
    head = re.search(r"\b(?:which|show(?: me)?|list|top(?: \d+)?|rank)\s+(?:the\s+)?", text)
    tail = re.search(r"\b(?:group(?:ed)? by|breakdown by|by|per)\s+(.+)", text)
    dimensions = catalog[source]["dimensions"]
    group = dimension_mentions(text[head.end():], dimensions, at_start=True) if head else []
    if tail:
        group.extend(dimension_mentions(tail[1], dimensions))
    return source, metrics[:5], list(dict.fromkeys(group))[:5]


def dimension_mentions(text, available, *, at_start=False):
    spans = sorted(
        (match.start(), -len(match[0]), match.end(), key)
        for key, pattern in GROUP_TERMS.items() if key in available
        for match in re.finditer(r"\b(?:" + pattern + r")\b", text)
        if not at_start or match.start() == 0
    )
    selected = []
    end = 0
    for start, _, stop, key in spans:
        if start >= end:
            selected.append(key)
            end = stop
    return selected


def grounded_filters(filters, request, context):
    message = request.message.casefold()
    old = context.filters if context else []
    def grounded(entry):
        values = entry.value if isinstance(entry.value, list) else [entry.value]
        if entry in old:
            return True
        normal = {"cash":"cash", "bank_transfer":"bank transfer", "card":"card"}
        literals = [normal.get(str(value).casefold(), str(value).casefold()) for value in values]
        report_words = {"most", "least", "highest", "lowest", "top", "bottom", "all", "those", "our", "any"}
        return all(value in message and (value not in report_words or f'"{value}"' in message) for value in literals)
    return [entry for entry in filters if grounded(entry)]


def plan_analysis(ollama, request):
    catalog = request.analytics_catalog
    previous = request.previous_report or {}
    follow_up = re.match(r"\s*(?:only|filter|group|sort|what about|show (?:that|them|those|the first))\b", request.message, re.I)
    context = previous.get("analysis") if follow_up and previous.get("tool") == "analysis" else None
    if isinstance(context, dict):
        context = Analysis.model_validate(context)
    source, measures, groups = meaning(request.message, catalog, context)
    if source and (source not in catalog or any(metric not in catalog[source]["metrics"] for metric in measures)):
        return Plan(tool="clarify", text="That reporting area or measure is unavailable to your account.")
    choices = {source: catalog[source]} if source else catalog
    schema = Analysis.model_json_schema()
    schema["properties"]["dataset"]["enum"] = list(choices)
    if source:
        schema["properties"]["dimensions"]["items"]["enum"] = list(choices[source]["dimensions"])
        schema["properties"]["metrics"]["items"]["enum"] = list(choices[source]["metrics"])
    rules = (
        "Make one read-only analytical request using ONLY the keys in the supplied catalog. "
        "Choose the dataset whose event is counted: actual handovers and completed hires are rentals, "
        "reservations are bookings, earnings are invoices and actual customer payments are receipts. "
        "Fleet is for the registered inventory including vehicles never rented. "
        "Each field, metric and filter must belong to that dataset. No SQL. "
        "Use only filters the person explicitly requested; copying words about the report into filters makes it wrong. "
        "Apply a brand filter only when a brand name appears in the request. The status value Completed is for actual rentals. "
        "For a ranking put the measure in metrics and sort on it. For a threshold filter include that measure in metrics. "
        "Use month for multi-month comparisons. Use null for unused period, sort and limit. "
        "For all time omit dates. For detail, group by rental or booking and use useful fields such as vehicle and pickup. "
        "For a follow-up explicitly referring to a report, carry forward its plan and change the requested parts only."
    )
    messages = [{"role":"system","content":rules}, {"role":"user","content":json.dumps({
        "catalog":choices, "required_metrics":measures, "requested_groups":groups, "business_date":request.business_date,
        "previous_analysis":context.model_dump() if context else None, "request":request.message,
    }, ensure_ascii=False)}]
    resolved = period_for(request.message, request.business_date)
    for _ in range(2):
        reply = ollama.request("/api/chat", {"model":ollama.model, "messages":messages,"format":schema,
                                          "stream":False,"options":{"num_ctx":4096,"temperature":0,"num_predict":420}}, timeout=28)
        try:
            result = Analysis.model_validate_json(reply["message"]["content"])
            result = result.model_copy(update=resolved)
            if source and result.dataset != source:
                raise ValueError("Wrong reporting area.")
            if measures:
                result = result.model_copy(update={"metrics":measures})
            if groups:
                result = result.model_copy(update={"dimensions":groups})
            filters = grounded_filters(result.filters, request, context)
            if result.dataset == "rentals" and "brand" in choices[result.dataset]["dimensions"]:
                named_brand = re.search(r"\b(?:rented|hired)\s+(?:an? |the )?([A-Za-z][\w-]*(?:\s+[\w-]+){0,2}?)\s+vehicles?\b", request.message, re.I)
                if named_brand and not re.match(r"(?:some|any|our|different|several|more|fewer|at|same|one|two|most|least|top|all)\b", named_brand[1], re.I):
                    brand = named_brand[1]
                    filters = [
                        entry for entry in filters
                        if entry.field != "brand"
                        and not (
                            entry.field in {"customer", "vehicle", "model"}
                            and isinstance(entry.value, str)
                            and entry.value.casefold() in brand.casefold()
                        )
                    ]
                    filters.append(AnalysisFilter(field="brand", op="eq", value=brand))
            if measures and result.dimensions:
                metric = measures[0]
                threshold = re.search(r"\b(more than|fewer than|at least|at most)\s+(\d+|one|two|three|four|five|six|seven|eight|nine|ten)\b", request.message, re.I)
                if threshold:
                    phrase, number = (value.casefold() for value in threshold.groups())
                    words = ["zero", "one", "two", "three", "four", "five", "six", "seven", "eight", "nine", "ten"]
                    operation = {"more than":"gt","fewer than":"lt","at least":"gte","at most":"lte"}[phrase]
                    value = int(number) if number.isdigit() else words.index(number)
                    filters = [
                        entry for entry in filters
                        if entry.field != metric
                        and not (isinstance(entry.value, str) and entry.value.casefold() == f"{phrase} {number}")
                    ]
                    filters.append(AnalysisFilter(field=metric, op=operation, value=value))
                if metric == "outstanding" and re.search(r"\b(?:outstanding|unpaid)\b", request.message, re.I) and not any(entry.field == metric for entry in filters):
                    filters.append(AnalysisFilter(field=metric, op="gt", value=0))
            if not resolved and not context:
                result = result.model_copy(update={"period":None, "from_date":None, "to_date":None})
            if source == "fleet" and re.search(r"\bnever\b", request.message, re.I):
                filters = [entry for entry in filters if entry.field != "rental_count"]
                filters.append(AnalysisFilter(field="rental_count", op="eq", value=0))
                if "vehicle" in choices[source]["dimensions"] and not result.dimensions:
                    result = result.model_copy(update={"dimensions":["vehicle"]})
            result = result.model_copy(update={"filters":filters})
            if result.sort and result.sort.field not in [*result.dimensions,*result.metrics]:
                result = result.model_copy(update={"sort":None})
            if measures and re.search(r"\b(?:highest|most|top|lowest|least|bottom)\b", request.message, re.I):
                ascending = re.search(r"\b(?:lowest|least|bottom)\b", request.message, re.I)
                result = result.model_copy(update={"sort":AnalysisSort(field=measures[0],direction="asc" if ascending else "desc")})
            if result.period == "this_and_last_month" and "month" not in result.dimensions:
                result = result.model_copy(update={"dimensions":result.dimensions[:4] + ["month"]})
            return Plan(tool="analysis", analysis=check_plan(result,catalog))
        except (ValueError,KeyError,TypeError):
            messages.append({"role":"user","content":"Return a complete corrected plan using only the provided keys. Check the requested date, grouping and metric."})
    return Plan(tool="clarify", text="I couldn’t build that report with the available measures. Which records should I group, and what would you like me to count or compare?")
