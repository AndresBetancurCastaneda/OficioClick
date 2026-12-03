from __future__ import annotations

from io import BytesIO
from typing import Any

import matplotlib

matplotlib.use("Agg")

import matplotlib.pyplot as plt
import pandas as pd
import seaborn as sns

RESERVATION_STATUSES = ("pendiente", "confirmada", "finalizada", "cancelada")
STATUS_LABELS = {
    "pendiente": "Pendientes",
    "confirmada": "Confirmadas",
    "finalizada": "Finalizadas",
    "cancelada": "Canceladas",
}


def _dataframe(rows: object, columns: tuple[str, ...]) -> pd.DataFrame:
    """Convierte una lista de filas agregadas al esquema tabular esperado."""
    if not isinstance(rows, list):
        raise ValueError("Expected a list of analytics rows.")
    return pd.DataFrame.from_records(rows, columns=columns)


def reservations_by_month(rows: object) -> pd.DataFrame:
    """Agrupa por mes y estado, rechazando conteos o etiquetas fuera del contrato."""
    columns = ("month", "status", "reservation_count")
    frame = _dataframe(rows, columns)
    if frame.empty:
        return pd.DataFrame(columns=RESERVATION_STATUSES, index=pd.Index([], name="month"))

    frame["month"] = pd.to_datetime(frame["month"], format="%Y-%m", errors="coerce")
    frame["reservation_count"] = pd.to_numeric(frame["reservation_count"], errors="coerce")
    if (
        frame["month"].isna().any()
        or frame["reservation_count"].isna().any()
        or frame["reservation_count"].lt(0).any()
        or not frame["status"].isin(RESERVATION_STATUSES).all()
    ):
        raise ValueError("Reservation analytics rows contain invalid values.")

    summary = frame.pivot_table(
        index="month",
        columns="status",
        values="reservation_count",
        aggfunc="sum",
        fill_value=0,
    )
    summary = summary.reindex(columns=RESERVATION_STATUSES, fill_value=0).sort_index()
    summary.index = summary.index.strftime("%Y-%m")
    summary.index.name = "month"
    return summary


def category_demand(rows: object) -> pd.DataFrame:
    """Resume reservas y servicios disponibles por categoría."""
    columns = ("category", "reservation_count", "available_service_count")
    frame = _dataframe(rows, columns)
    if frame.empty:
        return pd.DataFrame(columns=("category", "reservation_count", "available_service_count"))

    if frame["category"].isna().any() or frame["category"].astype(str).str.strip().eq("").any():
        raise ValueError("Category analytics rows contain an empty category.")
    for column in columns[1:]:
        frame[column] = pd.to_numeric(frame[column], errors="coerce")
        if frame[column].isna().any() or frame[column].lt(0).any():
            raise ValueError("Category analytics rows contain invalid counts.")

    return (
        frame.groupby("category", as_index=False)
        .agg(
            reservation_count=("reservation_count", "sum"),
            available_service_count=("available_service_count", "sum"),
        )
        .sort_values(["reservation_count", "category"], ascending=[False, True])
        .reset_index(drop=True)
    )


def category_rating_summary(rows: object) -> pd.DataFrame:
    """Calcula promedios ponderados por categoría a partir del conteo de estrellas."""
    columns = ("category", "stars", "rating_count")
    frame = _dataframe(rows, columns)
    if frame.empty:
        return pd.DataFrame(columns=("category", "average_stars", "rating_count"))

    if frame["category"].isna().any() or frame["category"].astype(str).str.strip().eq("").any():
        raise ValueError("Rating analytics rows contain an empty category.")
    frame["stars"] = pd.to_numeric(frame["stars"], errors="coerce")
    frame["rating_count"] = pd.to_numeric(frame["rating_count"], errors="coerce")
    if (
        frame["stars"].isna().any()
        or frame["stars"].lt(1).any()
        or frame["stars"].gt(5).any()
        or frame["rating_count"].isna().any()
        or frame["rating_count"].le(0).any()
    ):
        raise ValueError("Rating analytics rows contain invalid values.")

    frame["weighted_stars"] = frame["stars"] * frame["rating_count"]
    summary = frame.groupby("category", as_index=False).agg(
        weighted_stars=("weighted_stars", "sum"),
        rating_count=("rating_count", "sum"),
    )
    summary["average_stars"] = summary["weighted_stars"] / summary["rating_count"]
    return (
        summary[["category", "average_stars", "rating_count"]]
        .sort_values(["average_stars", "category"], ascending=[False, True])
        .reset_index(drop=True)
    )


def create_analytics_chart(payload: dict[str, Any]) -> bytes:
    """Renderiza en PNG las series mensuales, la demanda y las calificaciones."""
    monthly = reservations_by_month(payload.get("monthly_reservations"))
    demand = category_demand(payload.get("category_demand"))
    ratings = category_rating_summary(payload.get("category_ratings"))

    sns.set_theme(style="whitegrid")
    figure = plt.figure(figsize=(13, 9.5), layout="constrained")
    grid = figure.add_gridspec(2, 2, height_ratios=(1.1, 1))
    monthly_axis = figure.add_subplot(grid[0, :])
    demand_axis = figure.add_subplot(grid[1, 0])
    rating_axis = figure.add_subplot(grid[1, 1])
    figure.suptitle("Indicadores de OficioClick", fontsize=18, fontweight="bold")

    if monthly.empty or int(monthly.to_numpy().sum()) == 0:
        monthly_axis.text(0.5, 0.5, "Sin reservas registradas", ha="center", va="center")
        monthly_axis.set_axis_off()
    else:
        monthly.rename(columns=STATUS_LABELS).plot(
            kind="bar",
            stacked=True,
            ax=monthly_axis,
            color=("#e6a23c", "#4385c5", "#4b9b72", "#d45c5c"),
        )
        monthly_axis.set_title("Reservas por mes y estado actual")
        monthly_axis.set_xlabel("Mes de registro")
        monthly_axis.set_ylabel("Número de reservas")
        monthly_axis.tick_params(axis="x", rotation=35)
        monthly_axis.legend(title="Estado actual")

    if demand.empty or int(demand["reservation_count"].sum()) == 0:
        demand_axis.text(0.5, 0.5, "Sin reservas por categoría", ha="center", va="center")
        demand_axis.set_axis_off()
    else:
        demand_plot = demand.copy()
        demand_plot["category_label"] = demand_plot.apply(
            lambda row: f"{row['category']} ({int(row['available_service_count'])} disponibles)",
            axis=1,
        )
        sns.barplot(
            data=demand_plot,
            x="reservation_count",
            y="category_label",
            color="#2b6cb0",
            ax=demand_axis,
        )
        demand_axis.set_title("Demanda registrada por categoría")
        demand_axis.set_xlabel("Número de reservas")
        demand_axis.set_ylabel("Categoría")

    if ratings.empty:
        rating_axis.text(0.5, 0.5, "Sin calificaciones registradas", ha="center", va="center")
        rating_axis.set_axis_off()
    else:
        sns.barplot(
            data=ratings,
            x="average_stars",
            y="category",
            color="#4b9b72",
            ax=rating_axis,
        )
        rating_axis.set_title("Calificación promedio por categoría")
        rating_axis.set_xlabel("Promedio de estrellas (sobre 5)")
        rating_axis.set_ylabel("Categoría")
        rating_axis.set_xlim(0, 5.8)
        for position, row in ratings.reset_index(drop=True).iterrows():
            rating_axis.text(
                float(row["average_stars"]) + 0.08,
                position,
                f"{float(row['average_stars']):.2f} · n={int(row['rating_count'])}",
                va="center",
                fontsize=9,
            )

    output = BytesIO()
    figure.savefig(output, format="png", dpi=150, bbox_inches="tight")
    plt.close(figure)
    return output.getvalue()
