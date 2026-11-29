import unittest

from metrics import (
    category_demand,
    category_rating_summary,
    create_analytics_chart,
    reservations_by_month,
)


class AnalyticsMetricsTests(unittest.TestCase):
    def test_reservations_are_pivoted_by_month_and_status(self) -> None:
        result = reservations_by_month(
            [
                {"month": "2026-01", "status": "pendiente", "reservation_count": 2},
                {"month": "2026-01", "status": "finalizada", "reservation_count": 3},
                {"month": "2026-02", "status": "confirmada", "reservation_count": 1},
            ]
        )

        self.assertEqual(list(result.index), ["2026-01", "2026-02"])
        self.assertEqual(int(result.loc["2026-01", "pendiente"]), 2)
        self.assertEqual(int(result.loc["2026-01", "finalizada"]), 3)
        self.assertEqual(int(result.loc["2026-02", "confirmada"]), 1)

    def test_rating_average_uses_the_number_of_ratings_as_weight(self) -> None:
        result = category_rating_summary(
            [
                {"category": "Plomería", "stars": 2, "rating_count": 1},
                {"category": "Plomería", "stars": 5, "rating_count": 3},
            ]
        )

        self.assertAlmostEqual(float(result.iloc[0]["average_stars"]), 4.25)
        self.assertEqual(int(result.iloc[0]["rating_count"]), 4)

    def test_category_demand_orders_counts_and_keeps_available_services(self) -> None:
        result = category_demand(
            [
                {"category": "Aseo general", "reservation_count": 1, "available_service_count": 2},
                {"category": "Plomería", "reservation_count": 3, "available_service_count": 1},
            ]
        )

        self.assertEqual(result.iloc[0]["category"], "Plomería")
        self.assertEqual(int(result.iloc[0]["available_service_count"]), 1)

    def test_empty_payload_still_produces_a_png(self) -> None:
        image = create_analytics_chart(
            {
                "monthly_reservations": [],
                "category_demand": [],
                "category_ratings": [],
            }
        )

        self.assertTrue(image.startswith(b"\x89PNG\r\n\x1a\n"))

    def test_nonempty_payload_renders_all_three_charts(self) -> None:
        image = create_analytics_chart(
            {
                "monthly_reservations": [
                    {"month": "2026-01", "status": "finalizada", "reservation_count": 2},
                ],
                "category_demand": [
                    {
                        "category": "Plomería",
                        "reservation_count": 2,
                        "available_service_count": 1,
                    },
                ],
                "category_ratings": [
                    {"category": "Plomería", "stars": 4, "rating_count": 2},
                ],
            }
        )

        self.assertTrue(image.startswith(b"\x89PNG\r\n\x1a\n"))


if __name__ == "__main__":
    unittest.main()
