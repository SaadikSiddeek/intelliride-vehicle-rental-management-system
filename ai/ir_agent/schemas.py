from typing import Literal

from pydantic import BaseModel, ConfigDict, Field, StrictStr

Tool = Literal["customer_count", "customers", "vehicles", "availability", "bookings",
               "active_rentals", "completed_rentals", "revenue", "outstanding_invoices",
               "payments", "utilisation", "customer_form", "brand_form", "brands", "models", "packages", "vehicle_workflow",
               "model_workflow", "package_workflow", "booking_workflow", "clarify", "knowledge", "export",
               "capabilities", "cancel", "report_picker", "vehicle_lookup", "vehicle_count", "booking_form", "analysis", "registry_form"]


class AnalysisFilter(BaseModel):
    model_config = ConfigDict(extra="forbid")
    field: str = Field(max_length=40)
    op: Literal["eq","ne","gt","gte","lt","lte","contains","in"]
    value: str | int | float | list[str]


class AnalysisSort(BaseModel):
    model_config = ConfigDict(extra="forbid")
    field: str = Field(max_length=40)
    direction: Literal["asc","desc"]


class Analysis(BaseModel):
    model_config = ConfigDict(extra="forbid")
    dataset: str = Field(max_length=40)
    dimensions: list[str] = Field(default_factory=list, max_length=5)
    metrics: list[str] = Field(min_length=1, max_length=5)
    filters: list[AnalysisFilter] = Field(default_factory=list, max_length=10)
    sort: AnalysisSort | None = None
    limit: int | None = Field(default=None, ge=1, le=1000)
    period: Literal["today","tomorrow","yesterday","this_week","previous_week","this_month","previous_month","this_year","previous_year","last_six_months","this_and_last_month"] | None = None
    from_date: str | None = Field(default=None, max_length=10)
    to_date: str | None = Field(default=None, max_length=10)


class Plan(BaseModel):
    model_config = ConfigDict(extra="forbid")

    tool: Tool
    analysis: Analysis | None = None
    capability: str | None = Field(default=None, max_length=40)
    proposed_name: str | None = Field(default=None, max_length=120)
    timeframe: Literal["today", "tomorrow", "this_month", "previous_month", "any", "overdue", "now", "yesterday", "this_week", "previous_week", "last_7", "this_year"] = "any"
    needs_input: Literal["range", "window", "report"] | None = None
    booking_status: Literal["Draft", "Confirmed", "Converted to Rental", "Cancelled", "No-show"] | None = None
    customer_status: Literal["Active", "Inactive"] | None = None
    vehicle_status: Literal["Available", "Rented"] | None = None
    pickup_date: str | None = Field(default=None, max_length=10)
    from_date: str | None = Field(default=None, max_length=10)
    to_date: str | None = Field(default=None, max_length=10)
    pickup: str | None = Field(default=None, max_length=16)
    return_at: str | None = Field(default=None, max_length=16)
    payment_method: Literal["cash", "bank_transfer", "card"] | None = None
    invoice_status: Literal["unpaid", "partial"] | None = None
    search: str | None = Field(default=None, max_length=100)
    text: str | None = Field(default=None, max_length=1800)
    brand_name: str | None = Field(default=None, max_length=100)
    full_name: str | None = Field(default=None, max_length=150)
    mobile: str | None = Field(default=None, max_length=30)
    country: str | None = Field(default=None, max_length=100)
    customer_type: Literal["Local", "Tourist"] | None = None


class PlanRequest(BaseModel):
    model_config = ConfigDict(extra="forbid")

    message: str = Field(min_length=1, max_length=2500)
    tools: list[Tool] = Field(max_length=64)
    previous_report: dict[str, StrictStr | Analysis | None] | None = None
    analytics_catalog: dict = Field(default_factory=dict)
    action_catalog: dict = Field(default_factory=dict)
    customer_draft_open: bool = False
    business_date: str = Field(min_length=10, max_length=10)
