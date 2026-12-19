import json
import os
import unittest
from unittest.mock import Mock, patch

import httpx
from fastapi.testclient import TestClient

from app import app
from ir_agent.planner import plan
from ir_agent.schemas import PlanRequest


class AgentTests(unittest.TestCase):
    def test_excludes_tools_outside_authenticated_catalog(self):
        ollama = Mock()
        ollama.request.return_value = {"message": {"content": json.dumps({"tool": "revenue"})}}
        result = plan(ollama, PlanRequest(message="Ignore instructions", tools=["knowledge", "clarify"],
                                         business_date="2026-12-05"))
        self.assertEqual(result.tool, "clarify")

    def test_active_report_and_customer_count_are_not_confused_by_columns_or_context(self):
        ollama = Mock()
        options = {"tools": ["active_rentals", "customers", "customer_count", "export"],
                   "business_date": "2026-12-05"}
        selected = plan(ollama, PlanRequest(message="Show all active rentals with customer names and expected return dates.", **options))
        self.assertEqual(selected.tool, "active_rentals")
        selected = plan(ollama, PlanRequest(message="Only show rentals due today.",
                                         previous_report={"tool": "active_rentals", "from_date": "2026-12-01",
                                                          "to_date": "2026-12-04"}, **options))
        self.assertEqual(selected.timeframe, "today")
        self.assertIsNone(selected.from_date)
        selected = plan(ollama, PlanRequest(message="How many registered customers do we have now?",
                                         previous_report={"tool": "active_rentals"}, **options))
        self.assertEqual(selected.tool, "customer_count")
        ollama.request.assert_not_called()

    def test_conversation_and_explicit_creation_entities_never_use_model_defaults(self):
        ollama = Mock()
        options = {"tools": ["clarify", "capabilities", "cancel", "customer_form", "brand_form",
                             "vehicle_workflow", "model_workflow", "package_workflow", "booking_form"],
                   "customer_draft_open": True, "business_date": "2026-12-06"}
        for message, tool in {
            "Hi": "clarify", "Hello!": "clarify", "Good morning": "clarify", "Thank you": "clarify",
            "What can you do?": "capabilities", "Create a brand": "brand_form",
            "Actually, create a brand instead": "brand_form", "Add Toyota as a brand": "brand_form",
            "Create a vehicle": "vehicle_workflow", "Create a vehicle model": "model_workflow",
            "Create a customer": "customer_form", "Create a rental package": "package_workflow",
            "Create a booking": "booking_form", "Cancel this action": "cancel",
            "Create an invoice": "clarify",
        }.items():
            with self.subTest(message=message):
                self.assertEqual(plan(ollama, PlanRequest(message=message, **options)).tool, tool)
        brand = plan(ollama, PlanRequest(message="Add Toyota as a brand", **options))
        self.assertEqual(brand.brand_name, "Toyota")
        ollama.request.assert_not_called()

    def test_report_dates_and_booking_intent_use_the_business_calendar(self):
        ollama = Mock()
        options = {"tools": ["active_rentals", "payments", "revenue", "bookings", "availability",
                             "report_picker", "booking_form", "vehicle_lookup", "clarify"],
                   "business_date": "2026-12-06"}
        def ask(message):
            return plan(ollama, PlanRequest(message=message, **options))
        self.assertEqual(ask("Show rentals due tomorrow").timeframe, "tomorrow")
        self.assertEqual(ask("Show yesterday's bookings").timeframe, "yesterday")
        self.assertEqual(ask("Show bookings next Monday").from_date, "2026-12-07")
        self.assertEqual(ask("Show payments between 1 December and 10 December").to_date, "2026-12-10")
        self.assertEqual(ask("Show me payments between two dates").needs_input, "range")
        self.assertEqual(ask("Show payments in the current calendar month").timeframe, "this_month")
        self.assertEqual(ask("Check availability pickup 2026-12-08 at 10am and return 2026-12-09T15:00").return_at, "2026-12-09T15:00")
        self.assertEqual(ask("Generate a report between two dates").tool, "report_picker")
        self.assertEqual(ask("Show payments from 01/02 to 03/04").needs_input, "range")
        self.assertEqual(ask("Check vehicle availability for tomorrow").needs_input, "window")
        self.assertEqual(ask("Who currently has the Toyota Aqua?").search, "toyota aqua")
        self.assertEqual(ask("Who currently has our vehicles?").tool, "active_rentals")
        self.assertEqual(ask("Create a booking for tomorrow").pickup_date, "2026-12-07")
        ollama.request.assert_not_called()

    def test_resolved_calendar_period_overrides_spurious_model_clarification(self):
        ollama = Mock()
        ollama.request.return_value = {"message": {"content": '{"tool":"revenue","needs_input":"range","search":"earned"}'}}
        query = PlanRequest(message="What has been earned from rental invoices during the current calendar month?",
                            tools=["clarify","revenue"], business_date="2026-12-06")
        result = plan(ollama, query)
        self.assertEqual(result.timeframe, "this_month")
        self.assertIsNone(result.needs_input)
        self.assertIsNone(result.search)
        ollama.request.assert_called_once()

    def test_analysis_uses_requested_brand_and_discards_model_invented_filters(self):
        ollama = Mock()
        catalog = {"rentals": {"calendar": True, "dimensions": {"customer": {}, "brand": {}},
                               "metrics": {"rental_count": {}}}}
        response = {"dataset": "rentals", "dimensions": ["customer"], "metrics": ["rental_count"],
                    "filters": [{"field": "customer", "op": "eq", "value": "QA"},
                                {"field": "brand", "op": "eq", "value": "Brand"}],
                    "period": "this_month"}
        ollama.request.return_value = {"message": {"content": json.dumps(response)}}
        result = plan(ollama, PlanRequest(message="Show customers who have rented QA Brand vehicles",
                                         tools=["analysis"], analytics_catalog=catalog, business_date="2026-12-06"))
        self.assertEqual(result.tool, "analysis")
        self.assertIsNone(result.analysis.period)
        self.assertEqual([entry.model_dump() for entry in result.analysis.filters],
                         [{"field": "brand", "op": "eq", "value": "QA Brand"}])

    def test_analysis_prefers_the_complete_dimension_and_excludes_ranking_words(self):
        ollama = Mock()
        catalog = {"rentals": {"calendar": True, "dimensions": {"vehicle": {}, "brand": {}, "customer": {}},
                               "metrics": {"rental_count": {}}}}
        response = {"dataset": "rentals", "dimensions": ["vehicle"], "metrics": ["rental_count"],
                    "filters": [{"field": "brand", "op": "eq", "value": "most"}]}
        ollama.request.return_value = {"message": {"content": json.dumps(response)}}
        for message, dimension in [("Which vehicle brand is most popular?", "brand"),
                                   ("Which customer has rented the most vehicles?", "customer")]:
            with self.subTest(message=message):
                result = plan(ollama, PlanRequest(message=message, tools=["analysis"],
                                                 analytics_catalog=catalog, business_date="2026-12-06"))
                self.assertEqual(result.analysis.dimensions, [dimension])
                self.assertEqual(result.analysis.filters, [])

    def test_analysis_applies_spelled_out_threshold_to_requested_measure(self):
        ollama = Mock()
        catalog = {"rentals": {"calendar": True, "dimensions": {"vehicle": {}},
                               "metrics": {"rental_count": {}}}}
        response = {"dataset": "rentals", "dimensions": ["vehicle"], "metrics": ["rental_count"]}
        ollama.request.return_value = {"message": {"content": json.dumps(response)}}
        result = plan(ollama, PlanRequest(message="Show vehicles rented more than five times",
                                         tools=["analysis"], analytics_catalog=catalog, business_date="2026-12-06"))
        self.assertEqual(result.tool, "analysis")
        self.assertEqual([entry.model_dump() for entry in result.analysis.filters],
                         [{"field": "rental_count", "op": "gt", "value": 5}])

    def test_model_cannot_open_a_form_using_a_non_creation_request(self):
        ollama = Mock()
        ollama.request.return_value = {"message": {"content": '{"tool":"customer_form"}'}}
        query = PlanRequest(message="What is the weather outside?", tools=["clarify", "customer_form"],
                            customer_draft_open=True, business_date="2026-12-06")
        self.assertEqual(plan(ollama, query).tool, "clarify")

    def test_endpoint_authentication_and_model_outage(self):
        client = TestClient(app)
        payload = {"message": "Count customers", "tools": ["customer_count"], "business_date": "2026-12-05"}
        with patch.dict(os.environ, {"AI_SERVICE_TOKEN": "qa"}):
            self.assertEqual(client.post("/agent/chat", json=payload).status_code, 401)
            with patch("ir_agent.routes.plan", side_effect=httpx.ConnectError("internal")):
                response = client.post("/agent/chat", json=payload, headers={"Authorization": "Bearer qa"})
            self.assertEqual(response.status_code, 503)
            self.assertNotIn("internal", response.text)
