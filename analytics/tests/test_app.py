import unittest

from app import app


class AnalyticsApiTests(unittest.TestCase):
    def setUp(self) -> None:
        app.config["TESTING"] = True
        self.client = app.test_client()

    def test_health_endpoint_is_available(self) -> None:
        response = self.client.get("/health")

        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.get_json(), {"status": "ok"})

    def test_chart_endpoint_returns_a_png(self) -> None:
        response = self.client.post(
            "/charts",
            json={
                "monthly_reservations": [],
                "category_demand": [],
                "category_ratings": [],
            },
        )

        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.mimetype, "image/png")
        self.assertTrue(response.data.startswith(b"\x89PNG\r\n\x1a\n"))

    def test_chart_endpoint_rejects_non_object_payload(self) -> None:
        response = self.client.post("/charts", json=[])

        self.assertEqual(response.status_code, 400)


if __name__ == "__main__":
    unittest.main()
