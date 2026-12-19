import hashlib
import os
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parent
DOCUMENT = ROOT / "workflows.md"


def documents():
    return [(section.splitlines()[0], section.strip()) for section in re.split(r"(?m)^## ", DOCUMENT.read_text(encoding="utf-8")) if section.strip()]


def collection(ollama, create=False):
    import chromadb
    from chromadb.config import Settings

    path = Path(os.getenv("KNOWLEDGE_DB_PATH", str(ROOT.parent / "storage" / "agent_chroma")))
    client = chromadb.PersistentClient(path=str(path), settings=Settings(anonymized_telemetry=False))
    tags = ollama.request("/api/tags", timeout=4)["models"]
    digest = next((item["digest"] for item in tags if item["name"] == ollama.embedding), None)
    if not digest:
        raise ValueError("Configured embedding model is unavailable")
    name = "intelliride_" + hashlib.sha256(digest.encode()).hexdigest()[:16]
    return client.get_or_create_collection(name=name) if create else client.get_collection(name=name)


def build(ollama):
    target = collection(ollama, create=True)
    records = documents()
    ids = [hashlib.sha256(content.encode()).hexdigest() for _, content in records]
    existing = set(target.get(include=[])["ids"])
    changed = [(i, title, body) for i, (title, body) in zip(ids, records) if i not in existing]
    if changed:
        target.upsert(ids=[entry[0] for entry in changed],
                      documents=[entry[2] for entry in changed],
                      embeddings=ollama.embed([entry[2] for entry in changed]),
                      metadatas=[{"module": entry[1], "category": "workflow", "source": "workflows.md", "version": entry[0][:12]} for entry in changed])
    stale = sorted(existing.difference(ids))
    if stale:
        target.delete(ids=stale)
    return len(ids)


def retrieve(ollama, query):
    from chromadb.errors import NotFoundError

    try:
        target = collection(ollama)
    except NotFoundError:
        return []
    count = target.count()
    if not count:
        return []
    return target.query(query_embeddings=ollama.embed([query]), n_results=min(3, count), include=["documents"])["documents"][0]
