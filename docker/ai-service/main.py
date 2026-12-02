"""AulaX AI service (SPEC-021, ADR 0018).

Decoupled FastAPI microservice reachable only over the internal network.
Receives strictly pseudonymized prompts from Laravel's HttpAIServiceClient and
delegates generation to an interchangeable LLMProvider (Google Gemini by
default via GEMINI_API_KEY). Never logs prompts, responses or secrets.
"""

from __future__ import annotations

import hmac
import json
import os
import urllib.error
import urllib.request
from abc import ABC, abstractmethod
from typing import Literal, Optional

from fastapi import FastAPI, Header, HTTPException
from pydantic import BaseModel, Field

app = FastAPI(title="AulaX AI Service", version="1.0.0")


class GenerateRequest(BaseModel):
    feature: Literal[
        "descriptive_report",
        "evaluation_plan",
        "announcement_draft",
        "summons_draft",
        "section_risk_summary",
    ]
    system_instruction: str = Field(..., min_length=1, max_length=4000)
    prompt: str = Field(..., min_length=1, max_length=12000)
    max_output_chars: int = Field(default=2000, ge=100, le=8000)
    response_format: Literal["text", "json"] = "text"


class GenerateResponse(BaseModel):
    text: str
    provider: str
    model: Optional[str] = None
    input_tokens: int = 0
    output_tokens: int = 0


class ProviderUnavailableError(RuntimeError):
    """Raised when the configured LLM provider is unavailable or misconfigured."""


class LLMProvider(ABC):
    @abstractmethod
    def generate(self, req: GenerateRequest) -> GenerateResponse:
        raise NotImplementedError


class GeminiProvider(LLMProvider):
    """Google Gemini REST provider using only stdlib urllib (zero extra deps)."""

    def __init__(self, api_key: str, model: str, timeout: int = 18) -> None:
        self._api_key = api_key
        self._model = model
        self._timeout = timeout

    def generate(self, req: GenerateRequest) -> GenerateResponse:
        if not self._api_key:
            raise ProviderUnavailableError("GEMINI_API_KEY is not configured.")

        url = (
            f"https://generativelanguage.googleapis.com/v1beta/models/"
            f"{self._model}:generateContent"
        )

        generation_config: dict[str, object] = {
            "temperature": 0.4,
            "maxOutputTokens": max(256, min(2048, req.max_output_chars // 2)),
        }
        if req.response_format == "json":
            generation_config["responseMimeType"] = "application/json"

        body = {
            "systemInstruction": {"parts": [{"text": req.system_instruction}]},
            "contents": [{"role": "user", "parts": [{"text": req.prompt}]}],
            "generationConfig": generation_config,
        }

        request = urllib.request.Request(
            url=url,
            data=json.dumps(body).encode("utf-8"),
            headers={
                "Content-Type": "application/json",
                "x-goog-api-key": self._api_key,
            },
            method="POST",
        )

        try:
            with urllib.request.urlopen(request, timeout=self._timeout) as resp:
                raw = json.loads(resp.read().decode("utf-8"))
        except (urllib.error.URLError, TimeoutError, json.JSONDecodeError) as exc:
            raise ProviderUnavailableError("Upstream Gemini provider failed.") from exc

        candidates = raw.get("candidates") or []
        if not candidates:
            raise ProviderUnavailableError("Gemini returned no candidates.")

        parts = candidates[0].get("content", {}).get("parts") or []
        text = "".join(p.get("text", "") for p in parts if isinstance(p, dict)).strip()
        if not text:
            raise ProviderUnavailableError("Gemini returned empty text.")

        usage = raw.get("usageMetadata") or {}
        return GenerateResponse(
            text=text[: req.max_output_chars],
            provider="gemini",
            model=self._model,
            input_tokens=int(usage.get("promptTokenCount") or 0),
            output_tokens=int(usage.get("candidatesTokenCount") or 0),
        )


def build_provider() -> LLMProvider:
    provider_name = os.getenv("AI_PROVIDER", "gemini").strip().lower()
    if provider_name == "gemini":
        return GeminiProvider(
            api_key=os.getenv("GEMINI_API_KEY", "").strip(),
            model=os.getenv("GEMINI_MODEL", "gemini-2.5-flash").strip() or "gemini-2.5-flash",
            timeout=int(os.getenv("AI_PROVIDER_TIMEOUT", "18")),
        )
    raise ProviderUnavailableError(f"Unsupported AI_PROVIDER: {provider_name}")


def verify_internal_secret(provided: Optional[str]) -> None:
    expected = os.getenv("AI_SERVICE_SHARED_SECRET", "").strip()
    if expected and not hmac.compare_digest(provided or "", expected):
        raise HTTPException(status_code=401, detail="Unauthorized internal caller.")


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok", "service": "aulaix-ai-service"}


@app.post("/v1/generate", response_model=GenerateResponse)
def generate(
    payload: GenerateRequest,
    x_internal_secret: Optional[str] = Header(default=None, alias="X-Internal-Secret"),
) -> GenerateResponse:
    verify_internal_secret(x_internal_secret)
    try:
        return build_provider().generate(payload)
    except ProviderUnavailableError as exc:
        raise HTTPException(status_code=503, detail=str(exc)) from exc
