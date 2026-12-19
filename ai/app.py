from pathlib import Path

from dotenv import load_dotenv
from fastapi import FastAPI

from ir_agent.routes import router as agent_router
from ir_chatbot.routes import router as chatbot_router

load_dotenv(Path(__file__).with_name(".env"))
app = FastAPI(title="IntelliRide AI")
app.include_router(chatbot_router)
app.include_router(agent_router)


@app.get("/live")
def liveness():
    return {"status": "ok"}
