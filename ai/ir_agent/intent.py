"""Resolve explicit actions and conversational turns before model-based retrieval planning."""
import re
from datetime import date, timedelta
from difflib import get_close_matches

from .dates import date_scope
from .schemas import Plan

CREATION = {
    "brand": "brand_form", "vehicle brand": "brand_form", "customer": "customer_form",
    "vehicle": "vehicle_workflow", "vehicle model": "model_workflow", "model": "model_workflow",
    "rental package": "package_workflow", "package": "package_workflow", "booking": "booking_form",
    "reservation": "booking_form",
}


def explicit_plan(request):
    original = request.message.strip().rstrip(".!?")
    message = original.casefold().replace("’", "'")
    message = re.sub(r"\s+", " ", message).strip()
    if re.fullmatch(r"(hi|hello|hey)( there| intelliride)?|good (morning|afternoon|evening)", message):
        return Plan(tool="clarify", text="Hello! How can I help you with IntelliRide today?")
    if re.fullmatch(r"(thank you|thanks)( very much| a lot| for your help)?", message):
        return Plan(tool="clarify", text="You're welcome. Let me know if you need anything else.")
    if re.fullmatch(r"(what can you do|how can you help( me)?|show( me)? (your )?capabilities|help)", message):
        return Plan(tool="capabilities")
    if re.fullmatch(r"(please )?(cancel|discard|stop) (this |the |my )?(pending )?(action|task|form|creation)", message):
        return Plan(tool="cancel")
    write = re.fullmatch(r"(?:(?:actually|please|can you|could you|i want to)[ ,]+)*(create|add|register|make|set up|new)\s+(.+?)(?: instead| please)?", message)
    if not write:
        return None
    entity = re.sub(r"^(?:a|an|new|another)\s+", "", write[2])
    named_brand = re.fullmatch(r"(?:please\s+)?(?:add|register|create)\s+(.{1,100}?)\s+as\s+(?:a\s+)?(?:vehicle\s+)?brand", original, re.I)
    if named_brand:
        return Plan(tool="brand_form", brand_name=named_brand[1]) if "brand_form" in request.tools else denied()
    called_brand = re.fullmatch(r"(?:(?:please|actually)[ ,]+)?(?:add|register|create)\s+(?:a\s+)?(?:vehicle\s+)?brand\s+(?:named|called)\s+(.{1,100})", original, re.I)
    if called_brand:
        return Plan(tool="brand_form", brand_name=called_brand[1]) if "brand_form" in request.tools else denied()
    scheduled = re.fullmatch(r"(?:(?:please|can you|could you)[ ,]+)*(?:make|create|set up)\s+(?:a\s+)?(?:booking|reservation)\s+(?:for\s+)?(today|tomorrow)", message)
    if scheduled:
        pickup = date.fromisoformat(request.business_date) + timedelta(days=scheduled[1] == "tomorrow")
        return Plan(tool="booking_form", pickup_date=pickup.isoformat()) if "booking_form" in request.tools else denied()
    if re.match(r"^(?:booking|reservation)\s+(?:on|for)\b", entity):
        if "booking_form" not in request.tools:
            return denied()
        scope = date_scope(entity, request.business_date)
        pickup = scope.get("from_date") if scope.get("from_date") == scope.get("to_date") else None
        return Plan(tool="booking_form", pickup_date=pickup)
    named_customer = re.fullmatch(r"(?:(?:please|actually)[ ,]+)?(?:add|register|create)\s+(?:a\s+)?customer\s+(?:named|called)\s+(.{1,150})", original, re.I)
    if named_customer:
        return Plan(tool="customer_form", full_name=named_customer[1]) if "customer_form" in request.tools else denied()
    exact = CREATION.get(entity)
    if not exact and len(entity.split()) <= 3:
        possible = get_close_matches(entity, CREATION, n=1, cutoff=0.78)
        exact = CREATION[possible[0]] if possible else None
    if exact:
        return Plan(tool=exact) if exact in request.tools else denied()
    if entity.startswith(("a report", "report", "financial report", "customer report", "active rental report")):
        return None
    return Plan(tool="clarify", text="Which IntelliRide record would you like to create? I can explain a workflow or open a supported form.")


def denied():
    return Plan(tool="clarify", text="That operation is unavailable to your account.")
