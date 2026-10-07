"""
Сценарий нагрузки для jobflow API.

    locust -f scripts/locustfile.py --host http://localhost:8080

Переменные окружения:
    THINK_MIN / THINK_MAX — пауза между запросами в секундах (по умолчанию 0:
                            так меряется потолок сервера, а не скорость сценария)
    AUTH_EMAIL / AUTH_PASSWORD — если заданы, часть пользователей ходит с токеном;
                            такие запросы идут мимо кэша nginx
"""

import os
import random

from locust import HttpUser, between, task

THINK_MIN = float(os.getenv("THINK_MIN", "0"))
THINK_MAX = float(os.getenv("THINK_MAX", "0"))

BANKS = ["nbu", "sqb", "agro", "kapital", "hamkor", "ipoteka", "uzum", "tbc", "turon"]
QUERIES = ["python", "java", "аналитик", "devops", "процессинг", "sql", "react"]
BBOXES = [
    "69.1,41.2,69.4,41.4",   # Ташкент
    "55.9,37.1,73.2,45.6",   # весь Узбекистан
    "66.8,39.5,67.1,39.8",   # Самарканд
]


class Visitor(HttpUser):
    """Гость: лента, фильтры, карта, карточка вакансии — то, что закрывает кэш."""

    wait_time = between(THINK_MIN, THINK_MAX) if THINK_MAX else None
    offer_ids: list[str] = []

    def on_start(self) -> None:
        if not Visitor.offer_ids:
            response = self.client.get("/api/v1/offers?per_page=20", name="/offers [прогрев]")
            if response.ok:
                Visitor.offer_ids = [item["id"] for item in response.json().get("data", [])]

    @task(10)
    def feed(self) -> None:
        page = random.randint(1, 20)
        self.client.get(f"/api/v1/offers?per_page=20&page={page}", name="/offers")

    @task(4)
    def feed_by_bank(self) -> None:
        bank = random.choice(BANKS)
        self.client.get(f"/api/v1/offers?bank={bank}&per_page=20", name="/offers?bank")

    @task(3)
    def search(self) -> None:
        query = random.choice(QUERIES)
        self.client.get(f"/api/v1/offers?q={query}&per_page=20", name="/offers?q")

    @task(3)
    def facets(self) -> None:
        self.client.get("/api/v1/offers/facets", name="/offers/facets")

    @task(3)
    def map_points(self) -> None:
        bbox = random.choice(BBOXES)
        self.client.get(
            f"/api/v1/offers/map?bbox={bbox}&limit=600&fields=minimal",
            name="/offers/map",
        )

    @task(4)
    def offer(self) -> None:
        if Visitor.offer_ids:
            self.client.get(f"/api/v1/offers/{random.choice(Visitor.offer_ids)}", name="/offers/{id}")

    @task(2)
    def dictionaries(self) -> None:
        self.client.get(random.choice(["/api/v1/banks", "/api/v1/categories", "/api/v1/companies"]), name="/справочники")


class Candidate(HttpUser):
    """Кандидат с токеном: эти запросы кэш nginx не закрывает, их обслуживает PHP."""

    weight = 1
    wait_time = between(THINK_MIN, THINK_MAX) if THINK_MAX else None

    def on_start(self) -> None:
        email = os.getenv("AUTH_EMAIL")
        password = os.getenv("AUTH_PASSWORD")
        self.token = None

        if not email:
            return

        response = self.client.post(
            "/api/v1/auth/login",
            json={"email": email, "password": password, "device_name": "locust"},
            name="/auth/login",
        )
        if response.ok:
            self.token = response.json().get("token")

    @property
    def headers(self) -> dict:
        return {"Authorization": f"Bearer {self.token}"} if self.token else {}

    @task(5)
    def feed(self) -> None:
        if self.token:
            self.client.get("/api/v1/offers?per_page=20", headers=self.headers, name="/offers [с токеном]")

    @task(2)
    def bookmarks(self) -> None:
        if self.token:
            self.client.get("/api/v1/me/bookmarks", headers=self.headers, name="/me/bookmarks")

    @task(1)
    def resumes(self) -> None:
        if self.token:
            self.client.get("/api/v1/me/resumes", headers=self.headers, name="/me/resumes")
