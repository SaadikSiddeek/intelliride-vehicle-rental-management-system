from typing import Annotated, Literal

from pydantic import BaseModel, ConfigDict, Field, StringConstraints, model_validator

Text = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=6000)]

class Turn(BaseModel):
    model_config = ConfigDict(extra='forbid')
    role: Literal['user', 'assistant']
    content: Text


class ChatRequest(BaseModel):
    model_config = ConfigDict(extra='forbid')
    message: Text
    history: list[Turn] = Field(default_factory=list, max_length=20)

    @model_validator(mode='after')
    def valid_context(self):
        if sum(len(turn.content) for turn in self.history) + len(self.message) > 24000:
            raise ValueError('Conversation is too long. Start a new chat.')
        if self.history and (len(self.history) % 2 or any(
            turn.role != ('user' if index % 2 == 0 else 'assistant')
            for index, turn in enumerate(self.history)
        )):
            raise ValueError('History must contain complete alternating user and assistant turns.')
        return self

class PublicChatRequest(ChatRequest):
    knowledge: Annotated[str, StringConstraints(min_length=2, max_length=16000)]
