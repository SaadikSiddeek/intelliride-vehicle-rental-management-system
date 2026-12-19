import os
import secrets

from fastapi import Header, HTTPException

def authorized(authorization: str | None = Header(default=None)):
    token = os.getenv('AI_SERVICE_TOKEN', '')
    if not token:
        raise HTTPException(503, 'AI service authentication is not configured.')
    if not secrets.compare_digest(authorization or '', f'Bearer {token}'):
        raise HTTPException(401, 'Service authentication required.')
