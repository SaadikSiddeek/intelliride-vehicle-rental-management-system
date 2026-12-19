import os

from fastapi import APIRouter, Depends

from ir_agent.security import authorized
from .prompts import PUBLIC_SYSTEM, SYSTEM
from .schemas import ChatRequest, PublicChatRequest
from .service import complete_chat

router = APIRouter()

@router.get('/health', dependencies=[Depends(authorized)])
def health():
    return {'status': 'ready' if os.getenv('GROQ_API_KEY') else 'unconfigured',
            'provider_configured': bool(os.getenv('GROQ_API_KEY')),
            'provider_verified': False}


@router.post('/chat', dependencies=[Depends(authorized)])
def chat(request: ChatRequest):
    return complete_chat(request, SYSTEM)

@router.post('/public/chat', dependencies=[Depends(authorized)])
def public_chat(request: PublicChatRequest):
    return complete_chat(request, PUBLIC_SYSTEM + "\nVerified public product facts:\n" + request.knowledge)
