# 🍳 Plateforme Recipe AI - AI-Powered Recipe Platform

Intelligent recipe discovery and recommendation platform with AI-powered personalized suggestions.

## 📖 About

Plateforme Recipe AI is a modern web application that leverages artificial intelligence to help users discover, share, and organize recipes. The platform provides intelligent recommendations based on user preferences, dietary restrictions, and ingredient availability.

## ✨ Features

### 🔍 Smart Recipe Discovery
- ✅ Advanced recipe search
- ✅ Filter by cuisine, ingredients, cooking time
- ✅ Filter by dietary preferences
- ✅ Filter by difficulty level
- ✅ Search by nutritional values

### 🤖 AI-Powered Recommendations
- ✅ Personalized recipe suggestions
- ✅ Based on user preferences
- ✅ Based on cooking history
- ✅ Based on dietary restrictions
- ✅ Trending recipes
- ✅ Similar recipes

### 📚 Recipe Management
- ✅ Save favorite recipes
- ✅ Create recipe collections
- ✅ Rate and review recipes
- ✅ Add custom notes
- ✅ Share recipes with friends
- ✅ User recipe creation

### 👨‍⚠️ User Profiles
- ✅ User accounts
- ✅ Dietary preferences
- ✅ Cooking skill level
- ✅ Ingredient preferences
- ✅ Kitchen equipment
- ✅ Favorite cuisines

### 🛒 Shopping Integration
- ✅ Generate shopping lists
- ✅ Auto-scaled ingredient quantities
- ✅ Export shopping lists
- ✅ Check ingredient availability
- ✅ Price comparison (optional)

### 📊 Nutrition Information
- ✅ Nutritional data per recipe
- ✅ Calorie tracking
- ✅ Macro nutrients breakdown
- ✅ Allergen information
- ✅ Dietary compliance

### 💬 Community Features
- ✅ Recipe reviews and ratings
- ✅ User comments and discussion
- ✅ Follow favorite chefs
- ✅ Share cooking tips
- ✅ Community contests

### 📱 Responsive Design
- ✅ Desktop application
- ✅ Tablet optimization
- ✅ Mobile-friendly
- ✅ Progressive web app (PWA)

## 🛠️ Technology Stack

### Frontend
- **React.js**: UI framework
- **JavaScript/ES6+**: Programming language
- **HTML5/CSS3**: Structure and styling
- **Responsive Design**: Mobile-first approach
- **State Management**: Context API or Redux (optional)

### Backend
- **Node.js/Express**: Server framework
- **REST API**: API architecture
- **Authentication**: JWT tokens
- **Validation**: Input validation

### Database
- **MongoDB/MySQL**: Data persistence
- **Caching**: Redis (optional)

### AI/ML Components
- **Machine Learning**: Recommendation engine
- **Natural Language Processing**: Recipe parsing
- **Classification**: Dietary restrictions
- **Collaborative Filtering**: User-based recommendations

### Development Tools
- **Vite**: Build tool
- **npm/yarn**: Package manager
- **Git**: Version control

## 🚀 Installation

### Prerequisites
```
✓ Node.js 14+
✓ npm or yarn
✓ Git
✓ MongoDB/MySQL (optional)
```

### Installation Steps

#### 1. Clone Repository
```bash
git clone https://github.com/ayman-06-stack/plateforme-recipe-ai.git
cd plateforme-recipe-ai
```

#### 2. Install Frontend Dependencies
```bash
cd frontend
npm install
```

#### 3. Install Backend Dependencies (if applicable)
```bash
cd ../backend
npm install
```

#### 4. Configure Environment
```bash
# Create .env file
cp .env.example .env

# Add your configuration:
# REACT_APP_API_URL=http://localhost:5000
# AI_MODEL_API_KEY=your_api_key
# DATABASE_URL=your_database_url
```

#### 5. Start Development Server

Frontend:
```bash
cd frontend
npm run dev
# Access at http://localhost:3000
```

Backend (if applicable):
```bash
cd backend
npm run dev
# Server runs at http://localhost:5000
```

## 📁 Project Structure

```
plateforme-recipe-ai/
├── frontend/
│   ├── src/
│   │   ├── components/
│   │   │   ├── RecipeCard.jsx
│   │   │   ├── RecipeSearch.jsx
│   │   │   ├── RecommendationPanel.jsx
│   │   │   ├── UserProfile.jsx
│   │   │   └── ShoppingList.jsx
│   │   ├── pages/
│   │   │   ├── Home.jsx
│   │   │   ├── RecipeDetail.jsx
│   │   │   ├── Profile.jsx
│   │   │   ├── Favorites.jsx
│   │   │   └── MyRecipes.jsx
│   │   ├── services/
│   │   │   ├── api.js
│   │   │   ├── authService.js
│   │   │   └── recipeService.js
│   │   ├── context/
│   │   │   └── UserContext.js
│   │   ├── App.jsx
│   │   └── main.jsx
│   ├── public/
│   ├── package.json
│   └── vite.config.js
├── backend/
│   ├── routes/
│   │   ├── recipes.js
│   │   ├── users.js
│   │   └── recommendations.js
│   ├── controllers/
│   ├── models/
│   ├── middleware/
│   ├── ai/
│   │   └── recommendations.js
│   ├── server.js
│   └── package.json
├── README.md
└── .env.example
```

## 🍳 Recipe Data Model

```javascript
{
  id: "recipe_123",
  title: "Pasta Carbonara",
  description: "Classic Italian pasta dish",
  image: "url_to_image",
  author: {
    id: "user_456",
    name: "Chef Name",
    avatar: "url_to_avatar"
  },
  ingredients: [
    { name: "Pasta", quantity: 400, unit: "g" },
    { name: "Eggs", quantity: 3, unit: "piece" },
    { name: "Bacon", quantity: 200, unit: "g" }
  ],
  instructions: [
    "Boil pasta...",
    "Prepare sauce...",
    "Mix ingredients..."
  ],
  cuisine: "Italian",
  difficulty: "medium",
  cookTime: 20,
  prepTime: 10,
  servings: 4,
  calories: 450,
  dietary: ["vegetarian_option"],
  tags: ["pasta", "italian", "quick"],
  ratings: {
    average: 4.5,
    count: 128
  },
  reviews: [
    {
      user: "User Name",
      rating: 5,
      comment: "Delicious!",
      date: "2024-01-15"
    }
  ]
}
```

## 🤖 AI Recommendation Engine

### Algorithm Components

#### 1. User Profiling
- Dietary preferences
- Ingredient preferences
- Cooking skill level
- Cuisine preferences
- Rating history

#### 2. Collaborative Filtering
- Similar users
- Similar recipes
- Rating patterns
- User behavior

#### 3. Content-Based Filtering
- Recipe features
- Ingredient similarity
- Cuisine matching
- Nutritional alignment

#### 4. Hybrid Approach
- Combine multiple algorithms
- Weight scoring factors
- Personalized ranking
- Real-time adjustment

### Recommendation API
```javascript
GET /api/recommendations
  ?userId=user_123
  &limit=10
  &excludeDietary=dairy,gluten
```

## 📊 Key Functionalities

### Recipe Search
```javascript
// Search with filters
GET /api/recipes/search?
  q=pasta
  &cuisine=italian
  &cookTime=30
  &difficulty=easy
  &dietary=vegan
```

### User Preferences
```javascript
// Get/Update user preferences
GET /api/users/preferences
PUT /api/users/preferences
{
  dietary: ["vegetarian", "gluten-free"],
  skillLevel: "intermediate",
  favoriteCuisines: ["Italian", "Asian"],
  allergies: ["peanuts", "shellfish"]
}
```

### Shopping List Generation
```javascript
// Generate shopping list from recipe
POST /api/shopping-list
{
  recipes: ["recipe_1", "recipe_2"],
  servings: {
    recipe_1: 2,
    recipe_2: 4
  }
}
```

## 🎨 UI Components

### Main Pages
- **Home**: Featured recipes, trending, personalized dashboard
- **Search**: Advanced recipe search with filters
- **Recipe Detail**: Full recipe information, reviews, ratings
- **User Profile**: Preferences, saved recipes, cooking history
- **My Recipes**: User-created recipes
- **Favorites**: Saved recipes collection
- **Shopping List**: Generated ingredient list

### Key Components
- Recipe card display
- Search filters
- Rating system
- Comment section
- Shopping list builder
- Recommendation carousel

## 🔒 Authentication & Security

- ✅ User registration and login
- ✅ JWT token-based authentication
- ✅ Password hashing
- ✅ Email verification
- ✅ Password reset
- ✅ Session management

## 📈 Performance Optimization

- ✅ Image optimization
- ✅ Lazy loading
- ✅ Caching strategies
- ✅ API response pagination
- ✅ Code splitting
- ✅ Bundle optimization

## 📱 Mobile Support

- Responsive design
- Touch-friendly interface
- Mobile navigation
- PWA support
- Offline access (cache)

## 🧪 Testing

```bash
# Run tests
npm test

# Run with coverage
npm test -- --coverage

# E2E tests
npm run test:e2e
```

## 🚀 Deployment

### Frontend (Vercel/Netlify)
```bash
npm run build
# Deploy build folder
```

### Backend (Heroku/AWS)
```bash
# Push to hosting platform
git push heroku main
```

## 📚 API Documentation

### Authentication
```
POST /api/auth/register
POST /api/auth/login
POST /api/auth/logout
GET  /api/auth/profile
```

### Recipes
```
GET    /api/recipes
POST   /api/recipes
GET    /api/recipes/:id
PUT    /api/recipes/:id
DELETE /api/recipes/:id
GET    /api/recipes/search
```

### Recommendations
```
GET /api/recommendations
GET /api/recommendations/trending
GET /api/recommendations/similar/:recipeId
```

## 🤝 Contributing

Contributions welcome! Please:

1. Fork repository
2. Create feature branch
3. Make your changes
4. Submit pull request

## 📝 License

MIT License - See LICENSE file

## 👤 Author

**Ayman Guendouz**
- GitHub: [@ayman-06-stack](https://github.com/ayman-06-stack)
- Email: aymanguendouz07@gmail.com
- LinkedIn: [Ayman Guendouz](https://www.linkedin.com/in/ayman-guendouz)

## 🙏 Acknowledgments

- AI/ML community
- Open source libraries
- Recipe data sources
- Design inspiration

---

⭐ **If this platform helped you, please leave a star!** ⭐
