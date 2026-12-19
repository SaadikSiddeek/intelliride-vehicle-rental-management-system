import httpx
from fastapi import APIRouter, Depends, HTTPException
from pydantic import ValidationError

from .ollama import Ollama
from .planner import plan
from .schemas import Plan, PlanRequest
from .security import authorized

router = APIRouter(prefix="/agent", dependencies=[Depends(authorized)])


@router.get("/health")
def health():
    ollama = Ollama()
    try:
        models = {row["name"] for row in ollama.request("/api/tags", timeout=4)["models"]}
    except (httpx.HTTPError, KeyError, TypeError, ValueError):
        models = set()
    return {"available": ollama.model in models, "model": ollama.model, "embedding_available": ollama.embedding in models}


@router.post("/chat", response_model=Plan)
def chat(request: PlanRequest):
    try:
        return plan(Ollama(), request)
    except httpx.TimeoutException:
        raise HTTPException(504, "Ollama took too long.") from None
    except httpx.HTTPError:
        raise HTTPException(503, "Ollama is unavailable or the configured model could not run.") from None
    except (ValidationError, TypeError, KeyError, ValueError):
        raise HTTPException(502, "Ollama returned an invalid plan.") from None
