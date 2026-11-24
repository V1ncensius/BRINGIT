-- Supports city-scoped team search and ELO leaderboard filtering.
CREATE INDEX idx_teams_city_verified ON teams (city, verified);
