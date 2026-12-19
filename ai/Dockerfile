FROM ghcr.io/astral-sh/uv:python3.13-bookworm-slim
WORKDIR /app
ENV UV_COMPILE_BYTECODE=1 UV_LINK_MODE=copy PYTHONUNBUFFERED=1
COPY pyproject.toml uv.lock ./
COPY src ./src
COPY README.md ./README.md
RUN uv sync --frozen --no-dev
COPY app.py ./app.py
COPY ir_chatbot ./ir_chatbot
COPY ir_agent ./ir_agent
CMD ["sh", "-c", "exec .venv/bin/uvicorn app:app --host 0.0.0.0 --port ${PORT:?PORT is required}"]
