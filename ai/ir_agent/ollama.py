import os

import httpx


class Ollama:
    def __init__(self):
        self.url = os.getenv("OLLAMA_BASE_URL", "http://127.0.0.1:11434").rstrip("/")
        self.model = os.getenv("OLLAMA_CHAT_MODEL", "llama3.2:latest")
        self.embedding = os.getenv("OLLAMA_EMBEDDING_MODEL", "mxbai-embed-large:latest")

    def request(self, path, payload=None, timeout=40):
        with httpx.Client(trust_env=False, timeout=httpx.Timeout(timeout, connect=3)) as client:
            response = client.request("POST" if payload is not None else "GET", self.url + path, json=payload)
            response.raise_for_status()
            return response.json()

    def embed(self, values):
        return self.request("/api/embed", {"model": self.embedding, "input": values, "truncate": False})["embeddings"]
