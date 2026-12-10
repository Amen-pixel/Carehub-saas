FROM node:22-alpine

WORKDIR /app

COPY package.json package-lock.json* ./
RUN npm ci || npm install

COPY . .

# Build de production (NEXT_PUBLIC_API_URL est évaluée au build :
# en déploiement, laisser vide pour passer par le proxy same-origin.)
RUN npm run build

EXPOSE 3000
CMD ["sh", "-c", "npm run start -- -H 0.0.0.0 -p ${PORT:-3000}"]
