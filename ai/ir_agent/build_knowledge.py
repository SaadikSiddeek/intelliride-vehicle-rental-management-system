from .knowledge import build
from .ollama import Ollama

if __name__ == "__main__":
    from dotenv import load_dotenv
    load_dotenv()
    print(f"Indexed {build(Ollama())} workflow sections.")
