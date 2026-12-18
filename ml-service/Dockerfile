FROM python:3.12-slim

WORKDIR /app

# xgboost needs the OpenMP runtime, which the slim image does not include
RUN apt-get update \
    && apt-get install -y --no-install-recommends libgomp1 curl \
    && rm -rf /var/lib/apt/lists/*

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

COPY app.py .
COPY constants.py .
COPY models ./models

EXPOSE 5001

CMD ["flask", "--app", "app", "run", "--host", "0.0.0.0", "--port", "5001"]
