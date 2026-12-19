"""Understand report periods without depending on model date arithmetic."""
import calendar
import re
from datetime import date, timedelta

MONTHS = {name.casefold(): index for index, name in enumerate(calendar.month_name) if name}
MONTHS.update({name[:3]: index for name, index in MONTHS.items()})
WEEKDAYS = {name.casefold(): index for index, name in enumerate(calendar.day_name)}
PERIODS = {"today": "today", "tomorrow": "tomorrow", "yesterday": "yesterday",
           "this week": "this_week", "last week": "previous_week", "last 7 days": "last_7",
           "this month": "this_month", "current month": "this_month", "current calendar month": "this_month",
           "last month": "previous_month", "previous calendar month": "previous_month", "this year": "this_year",
           "current calendar year": "this_year"}
MONTH = "|".join(sorted(MONTHS, key=len, reverse=True))
DATE = rf"(?:\d{{4}}-\d{{2}}-\d{{2}}|\d{{1,2}}\s+(?:{MONTH})(?:\s+\d{{4}})?|(?:{MONTH})\s+\d{{1,2}}(?:,?\s+\d{{4}})?)"


def calendar_date(text, year):
    if re.fullmatch(r"\d{4}-\d{2}-\d{2}", text):
        return date.fromisoformat(text)
    parts = text.replace(",", "").split()
    if parts[0].isdigit():
        day, month = parts[:2]
    else:
        month, day = parts[:2]
    return date(int(parts[2]) if len(parts) == 3 else year, MONTHS[month], int(day))


def date_scope(message, business_date):
    today = date.fromisoformat(business_date)
    lower = message.casefold()
    span = re.search(rf"\b(?:between|from)\s+({DATE})\s+(?:and|to|through)\s+({DATE})\b", lower)
    if span:
        try:
            start, end = [calendar_date(value, today.year) for value in span.groups()]
            if end >= start:
                return {"from_date": start.isoformat(), "to_date": end.isoformat()}
        except ValueError:
            pass
        return {"needs_input": "range"}
    if re.search(r"\b(?:between (?:any |two |specific )?dates|date range|custom dates)\b", lower) or re.search(r"\b\d{1,2}/\d{1,2}(?:/\d{2,4})?\b", lower):
        return {"needs_input": "range"}
    weekday = re.search(r"\bnext (" + "|".join(WEEKDAYS) + r")\b", lower)
    if weekday:
        target = today + timedelta(days=(WEEKDAYS[weekday[1]] - today.weekday()) % 7 or 7)
        return {"from_date": target.isoformat(), "to_date": target.isoformat()}
    single = re.search(rf"\b(?:on|for)\s+({DATE})\b", lower)
    if single:
        try:
            chosen = calendar_date(single[1], today.year).isoformat()
            return {"from_date": chosen, "to_date": chosen}
        except ValueError:
            return {"needs_input": "range"}
    for expression, relative in PERIODS.items():
        if re.search(r"\b" + expression + r"\b", lower):
            return {"timeframe": relative}
    return {}
