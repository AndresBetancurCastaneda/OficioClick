from __future__ import annotations

from io import BytesIO
from typing import Any

from flask import Flask, jsonify, request, send_file

from metrics import create_analytics_chart

app = Flask(__name__)
app.config["MAX_CONTENT_LENGTH"] = 2 * 1024 * 1024


@app.get("/health")
def health() -> tuple[dict[str, str], int]:
    """Expone una respuesta mínima para comprobar la disponibilidad del servicio."""
    return {"status": "ok"}, 200


@app.post("/charts")
def charts() -> Any:
    """Valida métricas agregadas y devuelve el gráfico como imagen PNG."""
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"error": "A JSON analytics payload is required."}), 400

    try:
        image = create_analytics_chart(payload)
    except (TypeError, ValueError) as error:
        app.logger.warning("Rejected invalid analytics chart payload: %s", error)
        return jsonify({"error": "The analytics data is invalid."}), 400

    return send_file(BytesIO(image), mimetype="image/png", max_age=0)


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=8000, debug=False)
