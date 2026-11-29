FROM python:3.12-slim

WORKDIR /app

COPY requirements.txt ./
RUN pip install --no-cache-dir -r requirements.txt \
    && useradd --create-home --uid 10001 analytics

COPY app.py metrics.py ./
COPY tests/ ./tests/

RUN chown -R analytics:analytics /app
USER analytics

EXPOSE 8000
CMD ["gunicorn", "--bind", "0.0.0.0:8000", "--workers", "1", "--threads", "2", "--timeout", "20", "app:app"]
