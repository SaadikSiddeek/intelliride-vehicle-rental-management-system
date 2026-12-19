import os

from fastapi import HTTPException
from openai import APIConnectionError, APIStatusError, APITimeoutError, OpenAI, RateLimitError

from .schemas import ChatRequest

def complete_chat(request: ChatRequest, system: str):
    key = os.getenv('GROQ_API_KEY')
    if not key:
        raise HTTPException(503, 'The AI provider is not configured.')
    messages = [{'role': 'system', 'content': system}]
    messages.extend(turn.model_dump() for turn in request.history)
    messages.append({'role': 'user', 'content': request.message})
    try:
        with OpenAI(api_key=key, base_url='https://api.groq.com/openai/v1', timeout=35, max_retries=0) as client:
            result = client.chat.completions.create(
                model=os.getenv('GROQ_MODEL', 'openai/gpt-oss-20b'),
                messages=messages, max_completion_tokens=1800,
            )
        reply = result.choices[0].message.content if result.choices else None
        if not reply or not reply.strip():
            raise HTTPException(502, 'The assistant returned an empty response. Please retry.')
        return {'reply': reply.strip()}
    except RateLimitError:
        raise HTTPException(429, 'The AI provider is busy. Wait a moment and retry.') from None
    except APITimeoutError:
        raise HTTPException(504, 'The AI provider took too long. Please retry.') from None
    except APIConnectionError:
        raise HTTPException(503, 'The AI provider is unreachable. Please retry.') from None
    except APIStatusError:
        raise HTTPException(502, 'The AI provider could not complete this request. Check server configuration or retry.') from None
    except HTTPException:
        raise
    except Exception:
        raise HTTPException(502, 'The AI response could not be processed. Please retry.') from None
